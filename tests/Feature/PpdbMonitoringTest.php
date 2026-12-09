<?php

namespace Tests\Feature;

use App\Models\PpdbOriginImport;
use App\Models\PpdbOriginRow;
use App\Models\PpdbTargetSchool;
use App\Models\PpdbVisit;
use App\Models\Role;
use App\Models\School;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PpdbMonitoringTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        // The demo seeder ships PPDB sample data; every test builds its own records.
        PpdbOriginRow::query()->delete();
        PpdbOriginImport::query()->delete();
        PpdbVisit::query()->delete();
        PpdbTargetSchool::query()->delete();
    }

    private function pageProps(string $url): array
    {
        $response = $this->get($url);
        $response->assertOk();

        return $response->viewData('page')['props'] ?? [];
    }

    private function officer(School $school, string $email = 'officer@siswahub.test'): User
    {
        $account = User::create([
            'name' => 'PPDB Officer',
            'email' => $email,
            'password' => Hash::make('password'),
            'school_id' => $school->id,
            'branch_id' => $school->branches()->value('id'),
            'is_active' => true,
        ]);

        $account->roles()->sync([Role::where('slug', 'ppdb_officer')->firstOrFail()->id]);

        return $account;
    }

    private function target(School $school, array $attributes = []): PpdbTargetSchool
    {
        return PpdbTargetSchool::create([
            'school_id' => $school->id,
            'name' => 'SMP Negeri 1 Pekalongan',
            'npsn' => '20331901',
            'level' => 'smp',
            'status' => 'negeri',
            'district' => 'Pekalongan Barat',
            'city' => 'Pekalongan',
            'latitude' => -6.98,
            'longitude' => 110.41,
            'estimated_students' => 280,
            ...$attributes,
        ]);
    }

    public function test_check_in_inside_the_radius_is_verified(): void
    {
        $admin = User::where('email', 'admin@siswahub.test')->firstOrFail();
        $school = School::orderBy('code')->firstOrFail();
        $officerAccount = $this->officer($school);

        $this->actingAs($admin)->post('/ppdb/targets', [
            'school_id' => $school->id,
            'name' => 'SMP Negeri 7 Pekalongan',
            'level' => 'smp',
            'status' => 'negeri',
            'district' => 'Pekalongan Timur',
            'latitude' => -6.98,
            'longitude' => 110.41,
            'pic_user_id' => $officerAccount->id,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $target = PpdbTargetSchool::where('name', 'SMP Negeri 7 Pekalongan')->firstOrFail();

        $this->actingAs($officerAccount)->post('/ppdb/visits', [
            'target_school_id' => $target->id,
            'outcome' => 'visited',
            'visit_date' => now()->toDateString(),
            'method' => 'presentation',
            'checkin_latitude' => -6.9797,
            'checkin_longitude' => 110.4102,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $visit = PpdbVisit::where('target_school_id', $target->id)->firstOrFail();

        $this->assertTrue($visit->is_verified);
        $this->assertLessThanOrEqual(PpdbTargetSchool::VISIT_RADIUS_METERS, $visit->distance_meters);
        $this->assertDatabaseHas('ppdb_visits', ['id' => $visit->id, 'is_verified' => true, 'user_id' => $officerAccount->id]);
    }

    public function test_check_in_outside_the_radius_is_not_counted_as_visited(): void
    {
        $school = School::orderBy('code')->firstOrFail();
        $officerAccount = $this->officer($school);
        $target = $this->target($school, ['pic_user_id' => $officerAccount->id]);

        $this->actingAs($officerAccount)->post('/ppdb/visits', [
            'target_school_id' => $target->id,
            'outcome' => 'visited',
            'visit_date' => now()->toDateString(),
            'checkin_latitude' => -6.90,
            'checkin_longitude' => 110.41,
        ])->assertRedirect();

        $visit = PpdbVisit::where('target_school_id', $target->id)->firstOrFail();

        $this->assertFalse($visit->is_verified);
        $this->assertGreaterThan(PpdbTargetSchool::VISIT_RADIUS_METERS, $visit->distance_meters);

        $props = $this->pageProps('/ppdb');
        $this->assertSame(0, $props['summary']['visited']);
    }

    public function test_officer_cannot_check_in_for_another_officers_school(): void
    {
        $admin = User::where('email', 'admin@siswahub.test')->firstOrFail();
        $school = School::orderBy('code')->firstOrFail();
        $owner = $this->officer($school, 'owner@siswahub.test');
        $intruder = $this->officer($school, 'intruder@siswahub.test');

        $target = $this->target($school, ['pic_user_id' => $owner->id]);

        $this->actingAs($intruder)->post('/ppdb/visits', [
            'target_school_id' => $target->id,
            'outcome' => 'visited',
            'visit_date' => now()->toDateString(),
            'checkin_latitude' => -6.9797,
            'checkin_longitude' => 110.4102,
        ])->assertForbidden();

        $this->assertDatabaseMissing('ppdb_visits', ['target_school_id' => $target->id, 'user_id' => $intruder->id]);

        // The admin keeps the override, because the target belongs to a school they manage.
        $this->actingAs($admin)->post('/ppdb/visits', [
            'target_school_id' => $target->id,
            'outcome' => 'not_reached',
            'visit_date' => now()->toDateString(),
            'notes' => 'School closed for exams.',
        ])->assertRedirect()->assertSessionHasNoErrors();
    }

    public function test_school_admin_cannot_touch_ppdb_targets_from_another_school(): void
    {
        $principal = User::where('email', 'principal@siswahub.test')->firstOrFail();
        $ownSchool = School::findOrFail($principal->school_id);
        $foreignSchool = School::where('id', '!=', $ownSchool->id)->orderBy('code')->firstOrFail();

        $this->target($ownSchool, ['name' => 'SMP Negeri 4 Pekalongan', 'npsn' => '20331914']);
        $foreign = $this->target($foreignSchool, ['name' => 'SMP Negeri 5 Pekalongan', 'npsn' => '20331915']);

        $this->actingAs($principal);
        $this->put('/ppdb/targets/'.$foreign->id, [
            'school_id' => $foreign->school_id,
            'name' => 'Hijacked school',
            'level' => 'smp',
            'status' => 'negeri',
        ])->assertForbidden();

        $props = $this->pageProps('/ppdb/targets');
        $visibleIds = collect($props['targets']['data'])->pluck('id');

        $this->assertTrue($visibleIds->isNotEmpty());
        $this->assertFalse($visibleIds->contains($foreign->id));
    }

    public function test_pdf_import_matches_origin_schools_and_report_computes_effectiveness(): void
    {
        $admin = User::where('email', 'admin@siswahub.test')->firstOrFail();
        $school = School::orderBy('code')->firstOrFail();
        $officerAccount = $this->officer($school);

        $visited = $this->target($school, [
            'name' => 'SMP Negeri 1 Pekalongan',
            'npsn' => '20331911',
            'pic_user_id' => $officerAccount->id,
        ]);
        $notVisited = $this->target($school, [
            'name' => 'SMP Negeri 2 Pekalongan',
            'npsn' => '20331912',
            'district' => 'Pekalongan Timur',
        ]);

        $this->actingAs($officerAccount)->post('/ppdb/visits', [
            'target_school_id' => $visited->id,
            'outcome' => 'visited',
            'visit_date' => now()->toDateString(),
            'brochure_count' => 100,
            'audience_count' => 80,
            'checkin_latitude' => -6.9797,
            'checkin_longitude' => 110.4102,
            'accuracy_meters' => 15,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $file = UploadedFile::fake()->createWithContent('rekap-pendaftar.pdf', $this->textPdf([
            'SMPN 1 Pekalongan 12',
            'SMP Negeri 2 Pekalongan 8',
            'SMP Muhammadiyah 3 Pekalongan 5',
        ]));

        $this->actingAs($admin)->post('/ppdb/imports', [
            'school_id' => $school->id,
            'period_label' => 'PPDB 2026/2027',
            'file' => $file,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $import = PpdbOriginImport::latest('created_at')->firstOrFail();

        $this->assertSame(3, $import->total_rows);
        $this->assertSame(2, $import->matched_rows);

        $matched = PpdbOriginRow::where('import_id', $import->id)->whereNotNull('target_school_id')->get();
        $this->assertEqualsCanonicalizing([12, 8], $matched->pluck('applicant_count')->all());

        $this->assertDatabaseHas('ppdb_origin_rows', [
            'import_id' => $import->id,
            'raw_name' => 'SMPN 1 Pekalongan 12',
            'target_school_id' => $visited->id,
            'applicant_count' => 12,
        ]);

        $this->assertSame(1, PpdbOriginRow::where('import_id', $import->id)->whereNull('target_school_id')->count());

        $props = $this->pageProps('/ppdb/reports');
        $this->assertSame(25, $props['summary']['applicants']);
        $this->assertSame(12, $props['summary']['applicants_from_visited']);
        $this->assertSame(48.0, $props['summary']['effectiveness']);
        $this->assertSame(1, $props['summary']['visited']);

        // Brochure effectiveness: 100 brochures at the visited school, 12 applicants from it.
        $this->assertSame(100, $props['summary']['brochures']);
        $this->assertSame(12.0, $props['summary']['conversion']);
        $visitedRow = collect($props['schools'])->firstWhere('id', $visited->id);
        $this->assertSame(100, $visitedRow['brochures']);
        $this->assertSame(12.0, $visitedRow['conversion']);
        $this->assertSame(80, $visitedRow['audience']);

        // The unvisited target keeps its applicants but must not count as an effective visit.
        $this->assertSame(8, collect($props['schools'])->firstWhere('id', $notVisited->id)['applicants']);
        $this->assertSame('pending', collect($props['schools'])->firstWhere('id', $notVisited->id)['state']);
    }

    public function test_csv_import_mapping_is_remembered_as_an_alias(): void
    {
        $admin = User::where('email', 'admin@siswahub.test')->firstOrFail();
        $school = School::orderBy('code')->firstOrFail();
        $target = $this->target($school, ['name' => 'SMP Negeri 3 Pekalongan', 'npsn' => '20331913']);

        Storage::fake('local');

        $csv = "Asal Sekolah;Jumlah\nSMP N 3 Pekalongan;7\nSMP Bina Insani;3\n";
        $file = UploadedFile::fake()->createWithContent('rekap.csv', $csv);

        $this->actingAs($admin)->post('/ppdb/imports', [
            'school_id' => $school->id,
            'period_label' => 'PPDB 2026/2027',
            'file' => $file,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $import = PpdbOriginImport::latest('created_at')->firstOrFail();
        $this->assertSame(2, $import->total_rows);
        $this->assertSame(1, $import->matched_rows);

        // The raw applicant file is deleted as soon as the origin rows are extracted.
        $this->assertNull($import->file_path);
        $this->assertSame([], Storage::disk('local')->allFiles('ppdb-origin'));

        $unmatched = PpdbOriginRow::where('import_id', $import->id)->whereNull('target_school_id')->firstOrFail();
        $this->assertSame('SMP Bina Insani', $unmatched->raw_name);
        $this->assertSame(3, $unmatched->applicant_count);

        $this->actingAs($admin)->patch('/ppdb/imports/'.$import->id.'/rows/'.$unmatched->id, [
            'target_school_id' => $target->id,
            'applicant_count' => 3,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('ppdb_origin_rows', [
            'id' => $unmatched->id,
            'target_school_id' => $target->id,
            'match_type' => 'manual',
            'applicant_count' => 3,
        ]);

        $this->assertContains('SMP Bina Insani', $target->fresh()->aliasList());
        $this->assertSame(2, $import->fresh()->matched_rows);
    }

    public function test_numbered_schools_are_never_fuzzy_matched_across_numbers(): void
    {
        $admin = User::where('email', 'admin@siswahub.test')->firstOrFail();
        $school = School::orderBy('code')->firstOrFail();

        $one = $this->target($school, ['name' => 'SMP Negeri 1 Kedungwuni', 'npsn' => '20331921']);
        $two = $this->target($school, ['name' => 'SMP Negeri 2 Kedungwuni', 'npsn' => '20331922']);

        $csv = "Asal Sekolah;Jumlah\nSMPN 1 Kedungwuni;5\nSMPN 2 Kedungwuni;4\nSMPN 3 Kedungwuni;3\n";

        $this->actingAs($admin)->post('/ppdb/imports', [
            'school_id' => $school->id,
            'period_label' => 'PPDB 2026/2027',
            'file' => UploadedFile::fake()->createWithContent('rekap.csv', $csv),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $import = PpdbOriginImport::latest('created_at')->firstOrFail();
        $this->assertSame(3, $import->total_rows);
        $this->assertSame(2, $import->matched_rows);

        $this->assertDatabaseHas('ppdb_origin_rows', [
            'import_id' => $import->id,
            'raw_name' => 'SMPN 1 Kedungwuni',
            'target_school_id' => $one->id,
            'applicant_count' => 5,
        ]);
        $this->assertDatabaseHas('ppdb_origin_rows', [
            'import_id' => $import->id,
            'raw_name' => 'SMPN 2 Kedungwuni',
            'target_school_id' => $two->id,
            'applicant_count' => 4,
        ]);

        // "SMPN 3 Kedungwuni" is ~90% similar to both targets but has a different school number,
        // so it must stay unmatched for manual review instead of being guessed.
        $this->assertDatabaseHas('ppdb_origin_rows', [
            'import_id' => $import->id,
            'raw_name' => 'SMPN 3 Kedungwuni',
            'target_school_id' => null,
            'match_type' => 'none',
        ]);
    }

    public function test_admin_can_manually_verify_an_out_of_range_visit_and_it_counts_in_the_report(): void
    {
        $admin = User::where('email', 'admin@siswahub.test')->firstOrFail();
        $school = School::orderBy('code')->firstOrFail();
        $officerAccount = $this->officer($school);
        $target = $this->target($school, ['pic_user_id' => $officerAccount->id]);

        $this->actingAs($officerAccount)->post('/ppdb/visits', [
            'target_school_id' => $target->id,
            'outcome' => 'visited',
            'visit_date' => now()->toDateString(),
            'brochure_count' => 50,
            'audience_count' => 30,
            'checkin_latitude' => -6.90,
            'checkin_longitude' => 110.41,
            'accuracy_meters' => 35,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $visit = PpdbVisit::where('target_school_id', $target->id)->firstOrFail();
        $this->assertFalse($visit->is_verified);
        $this->assertSame(35, $visit->accuracy_meters);

        $props = $this->pageProps('/ppdb/reports');
        $this->assertSame(0, $props['summary']['visited']);
        $this->assertSame(0, $props['summary']['brochures']);

        $this->actingAs($admin)->post('/ppdb/visits/'.$visit->id.'/verify')->assertRedirect();

        $visit->refresh();
        $this->assertTrue($visit->is_verified);
        $this->assertSame($admin->id, $visit->verified_by);

        $props = $this->pageProps('/ppdb/reports');
        $this->assertSame(1, $props['summary']['visited']);
        $this->assertSame(50, $props['summary']['brochures']);
    }

    public function test_monitoring_report_exports_csv_and_pdf(): void
    {
        $admin = User::where('email', 'admin@siswahub.test')->firstOrFail();
        $this->actingAs($admin);

        $this->get('/ppdb/visits')->assertOk();
        $this->get('/ppdb/imports')->assertOk();

        $csv = $this->get('/ppdb/reports/export?format=csv');
        $csv->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csv->headers->get('content-type'));

        $this->get('/ppdb/reports/export?format=pdf')->assertOk();
    }

    public function test_officer_task_page_lists_reachable_schools_only(): void
    {
        $school = School::orderBy('code')->firstOrFail();
        $officerAccount = $this->officer($school);

        $this->target($school, ['name' => 'Assigned school', 'pic_user_id' => $officerAccount->id]);
        $this->target($school, ['name' => 'Unassigned school', 'npsn' => '20331902']);

        $otherSchool = School::whereKeyNot($school->id)->firstOrFail();
        $this->target($otherSchool, ['name' => 'Other school', 'npsn' => '20331903']);

        $this->actingAs($officerAccount);
        $props = $this->pageProps('/ppdb/tasks');
        $names = collect($props['targets'])->pluck('name')->all();

        $this->assertContains('Assigned school', $names);
        $this->assertContains('Unassigned school', $names);
        $this->assertNotContains('Other school', $names);
        $this->assertSame(2, $props['stats']['total']);
    }

    public function test_task_page_marks_a_visit_logged_today_as_done(): void
    {
        $school = School::orderBy('code')->firstOrFail();
        $officerAccount = $this->officer($school);
        $target = $this->target($school, ['pic_user_id' => $officerAccount->id]);

        PpdbVisit::create([
            'school_id' => $school->id,
            'target_school_id' => $target->id,
            'user_id' => $officerAccount->id,
            'outcome' => 'visited',
            'visit_date' => now()->toDateString(),
            'is_verified' => true,
        ]);

        $this->actingAs($officerAccount);
        $props = $this->pageProps('/ppdb/tasks');

        $this->assertTrue($props['targets'][0]['done_today']);
        $this->assertSame(1, $props['stats']['done_today']);
        $this->assertSame(0, $props['stats']['remaining']);
    }

    public function test_task_page_requires_ppdb_visit(): void
    {
        $school = School::orderBy('code')->firstOrFail();
        $teacher = $this->officer($school, 'teacher.ppdb@siswahub.test');
        $teacher->roles()->sync([Role::where('slug', 'teacher')->firstOrFail()->id]);

        $this->actingAs($teacher)->get('/ppdb/tasks')->assertForbidden();
    }

    /**
     * Minimal single-page PDF with a real text layer, so the parser is tested against
     * deterministic content instead of whatever a PDF writer happens to split into runs.
     *
     * @param  array<int, string>  $lines
     */
    private function textPdf(array $lines): string
    {
        $content = "BT\n/F1 12 Tf\n50 800 Td\n";

        foreach (array_values($lines) as $index => $line) {
            $escaped = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $line);
            $content .= ($index === 0 ? '' : "0 -18 Td\n")."({$escaped}) Tj\n";
        }

        $content .= "ET\n";

        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 5 0 R >> >> /Contents 4 0 R >>',
            '<< /Length '.strlen($content).">>\nstream\n".$content.'endstream',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [];

        foreach ($objects as $index => $body) {
            $offsets[$index + 1] = strlen($pdf);
            $pdf .= ($index + 1)." 0 obj\n".$body."\nendobj\n";
        }

        $xref = strlen($pdf);
        $pdf .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";

        foreach ($offsets as $offset) {
            $pdf .= str_pad((string) $offset, 10, '0', STR_PAD_LEFT)." 00000 n \n";
        }

        $pdf .= 'trailer'."\n<< /Size ".(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF\n";

        return $pdf;
    }
}
