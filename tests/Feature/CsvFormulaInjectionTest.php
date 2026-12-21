<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\CafeteriaInventoryItem;
use App\Models\LibraryMember;
use App\Models\LibraryVisit;
use App\Models\PpdbTargetSchool;
use App\Models\School;
use App\Models\User;
use App\Support\Csv;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CsvFormulaInjectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_csv_helper_neutralises_formula_prefixes(): void
    {
        $this->assertSame("'=1+1", Csv::safe('=1+1'));
        $this->assertSame("'+SUM(A1)", Csv::safe('+SUM(A1)'));
        $this->assertSame("'-2+3", Csv::safe('-2+3'));
        $this->assertSame("'@cmd", Csv::safe('@cmd'));
        $this->assertSame("' =1+1", Csv::safe(' =1+1'));
        $this->assertSame("'\t=1+1", Csv::safe("\t=1+1"));
        $this->assertSame('Nama biasa', Csv::safe('Nama biasa'));
        $this->assertSame(42, Csv::safe(42));
        $this->assertNull(Csv::safe(null));
    }

    public function test_report_export_neutralises_formula_values(): void
    {
        $admin = User::where('email', 'admin@siswahub.test')->firstOrFail();
        $school = School::orderBy('code')->firstOrFail();
        $school->update(['name' => '=evil-school']);

        $this->actingAs($admin);
        $csv = $this->get('/reports/export?format=csv')->assertOk();
        $content = $csv->streamedContent();

        $this->assertStringContainsString("'=evil-school", $content);
        $this->assertStringNotContainsString("\n=evil-school", $content);
    }

    public function test_ppdb_report_export_neutralises_formula_values(): void
    {
        $admin = User::where('email', 'admin@siswahub.test')->firstOrFail();
        $school = School::orderBy('code')->firstOrFail();

        PpdbTargetSchool::create([
            'school_id' => $school->id,
            'name' => '=evil-ppdb',
            'npsn' => '20331999',
            'level' => 'smp',
            'status' => 'negeri',
            'district' => 'Pekalongan Barat',
            'city' => 'Pekalongan',
            'latitude' => -6.98,
            'longitude' => 110.41,
        ]);

        $this->actingAs($admin);
        $csv = $this->get('/ppdb/reports/export?format=csv')->assertOk();
        $content = $csv->streamedContent();

        $this->assertStringContainsString("'=evil-ppdb", $content);
    }

    public function test_activity_log_export_neutralises_formula_values(): void
    {
        $admin = User::where('email', 'admin@siswahub.test')->firstOrFail();

        ActivityLog::create([
            'user_id' => $admin->id,
            'school_id' => $admin->school_id,
            'action' => '=evil-action',
            'method' => 'POST',
            'url' => '/settings/backup',
            'properties' => [],
        ]);

        $this->actingAs($admin);
        $csv = $this->get('/settings/activity-logs/export')->assertOk();
        $content = $csv->streamedContent();

        $this->assertStringContainsString("'=evil-action", $content);
    }

    public function test_library_visit_export_neutralises_formula_values(): void
    {
        $admin = User::where('email', 'admin@siswahub.test')->firstOrFail();
        $member = LibraryMember::query()->where('status', 'active')->firstOrFail();

        LibraryVisit::create([
            'school_id' => $member->school_id,
            'library_member_id' => $member->id,
            'visited_at' => now(),
            'purpose' => '=evil-purpose',
            'notes' => '+evil-notes',
            'recorded_by' => $admin->id,
        ]);

        $today = now()->toDateString();
        $this->actingAs($admin);
        $csv = $this->get('/library/visits/export?format=csv&from='.$today.'&to='.$today)->assertOk();
        $content = $csv->streamedContent();

        $this->assertStringContainsString("'=evil-purpose", $content);
        $this->assertStringContainsString("'+evil-notes", $content);
    }

    public function test_stock_card_export_neutralises_formula_values(): void
    {
        $admin = User::where('email', 'admin@siswahub.test')->firstOrFail();
        $school = School::orderBy('code')->firstOrFail();
        $branch = Branch::where('school_id', $school->id)->firstOrFail();

        $this->actingAs($admin);
        $this->post('/cafeteria/inventory', [
            'school_id' => $school->id,
            'branch_id' => $branch->id,
            'name' => '=evil-item',
            'category' => 'dry_goods',
            'unit' => 'kg',
            'quantity' => 5,
            'min_quantity' => 1,
        ])->assertRedirect();

        $item = CafeteriaInventoryItem::where('name', '=evil-item')->firstOrFail();
        $today = now()->toDateString();

        $csv = $this->get('/cafeteria/inventory/'.$item->id.'/stock-card/export?format=csv&from='.$today.'&to='.$today)->assertOk();
        $content = $csv->streamedContent();

        $this->assertStringContainsString("'=evil-item", $content);
    }
}
