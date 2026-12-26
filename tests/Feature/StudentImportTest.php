<?php

namespace Tests\Feature;

use App\Models\School;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class StudentImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed();
        $this->actingAs(User::where('email', 'admin@siswahub.test')->firstOrFail());
    }

    public function test_import_page_renders_and_template_downloads_from_csv_writer(): void
    {
        $this->assertSame(
            'Students/Import',
            $this->get('/students/import')->assertOk()->viewData('page')['component']
        );

        $response = $this->get('/students/import/template')->assertOk();

        $this->assertStringContainsString('text/csv', (string) $response->headers->get('content-type'));
        $this->assertStringContainsString('students-import-template.csv', (string) $response->headers->get('content-disposition'));

        $csv = $response->streamedContent();
        $header = str_getcsv(strtok($csv, "\n"));
        $this->assertSame('full_name', $header[0]);
        $this->assertContains('gender', $header);
        $this->assertContains('status', $header);

        // Template cells must never start with a spreadsheet formula trigger.
        foreach (str_getcsv(explode("\n", trim($csv))[1]) as $cell) {
            if ($cell === '') {
                continue;
            }
            $this->assertNotContains($cell[0], ['=', '+', '-', '@'], 'Cell must be written as text: '.$cell);
        }
    }

    public function test_csv_import_creates_valid_rows_and_reports_failed_rows(): void
    {
        $school = School::where('code', 'NGS')->firstOrFail();
        $existing = Student::whereNotNull('nisn')->firstOrFail();

        $csv = implode("\n", [
            'full_name,gender,status,nisn,classroom,birth_date,email,guardian_phone',
            'Siswa Impor Satu,male,active,8800000001,7A,2013-05-01,satu@example.test,081200000001',
            ',female,active,8800000002,7A,2013-05-02,,',
            'Siswa Impor Dua,female,active,'.$existing->nisn.',7B,2013-05-03,,',
            'Siswa Impor Tiga,female,active,8800000001,7C,2013-05-04,,',
            'Siswa Impor Empat,male,active,8800000003,7D,45000,bukan-email,',
        ]);

        $this->post('/students/import', [
            'school_id' => $school->id,
            'file' => UploadedFile::fake()->createWithContent('students.csv', $csv),
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertDatabaseHas('students', [
            'full_name' => 'Siswa Impor Satu',
            'school_id' => $school->id,
            'gender' => 'male',
            'status' => 'active',
            'nisn' => '8800000001',
            'classroom' => '7A',
            'birth_date' => '2013-05-01 00:00:00',
        ]);

        $this->assertSame(1, Student::whereIn('full_name', ['Siswa Impor Satu', 'Siswa Impor Dua', 'Siswa Impor Tiga', 'Siswa Impor Empat'])->count());

        $failures = session('student_import_failures');
        $this->assertIsArray($failures);
        $this->assertSame([3, 4, 5, 6], array_column($failures, 'row'));
        $this->assertStringContainsString('full name', strtolower(implode(' ', $failures[0]['errors'])));
        $this->assertStringContainsString('nisn', strtolower(implode(' ', $failures[1]['errors'])));
        $this->assertStringContainsString('nisn', strtolower(implode(' ', $failures[2]['errors'])));
        $this->assertStringContainsString('email', strtolower(implode(' ', $failures[3]['errors'])));

        $page = $this->get('/students/import')->assertOk()->viewData('page');
        $this->assertCount(4, $page['props']['failures']);
        $this->assertSame(3, $page['props']['failures'][0]['row']);
    }

    public function test_xlsx_import_converts_excel_date_serial_and_skips_blank_rows(): void
    {
        $school = School::where('code', 'NGS')->firstOrFail();
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::OVERWRITE);
        $zip->addFromString('xl/sharedStrings.xml', '<?xml version="1.0" encoding="UTF-8"?>'
            .'<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<si><t>full_name</t></si><si><t>gender</t></si><si><t>status</t></si><si><t>nisn</t></si>'
            .'<si><t>birth_date</t></si><si><t>Siswa Excel</t></si><si><t>female</t></si><si><t>active</t></si>'
            .'<si><t>7700000001</t></si></sst>');
        $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0" encoding="UTF-8"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
            .'<row r="1"><c r="A1" t="s"><v>0</v></c><c r="B1" t="s"><v>1</v></c><c r="C1" t="s"><v>2</v></c><c r="D1" t="s"><v>3</v></c><c r="E1" t="s"><v>4</v></c></row>'
            .'<row r="2"><c r="A2" t="s"><v>5</v></c><c r="B2" t="s"><v>6</v></c><c r="C2" t="s"><v>7</v></c><c r="D2" t="s"><v>8</v></c><c r="E2"><v>45000</v></c></row>'
            .'<row r="3"></row>'
            .'</sheetData></worksheet>');
        $zip->close();
        $bytes = file_get_contents($path);
        unlink($path);

        $upload = UploadedFile::fake()
            ->createWithContent('students.xlsx', $bytes)
            ->mimeType('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $this->post('/students/import', ['school_id' => $school->id, 'file' => $upload])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('students', [
            'full_name' => 'Siswa Excel',
            'nisn' => '7700000001',
            'birth_date' => '2023-03-15 00:00:00',
        ]);
        $this->assertSame([], session('student_import_failures'));
    }

    public function test_imported_cells_stay_plain_text_and_formula_values_are_not_sanitized_into_code(): void
    {
        $school = School::where('code', 'NGS')->firstOrFail();
        $csv = implode("\n", [
            'full_name,gender,status,guardian_phone,notes',
            '"=HYPERLINK(""http://evil.test"",""Klik"")",male,active,+628123456789,"@SUM(1,1)"',
        ]);

        $this->post('/students/import', [
            'school_id' => $school->id,
            'file' => UploadedFile::fake()->createWithContent('students.csv', $csv),
        ])->assertRedirect()->assertSessionHas('success');

        $student = Student::where('guardian_phone', '+628123456789')->firstOrFail();
        $this->assertSame('=HYPERLINK("http://evil.test","Klik")', $student->full_name);
        $this->assertSame('@SUM(1,1)', $student->notes);
    }

    public function test_import_requires_manage_permission_and_matching_school(): void
    {
        $school = School::where('code', 'NGS')->firstOrFail();
        $other = School::where('code', 'BCA')->firstOrFail();
        $csv = "full_name,gender,status\nSiswa Terlarang,male,active\n";

        $teacher = User::where('email', 'teacher@siswahub.test')->firstOrFail();
        $this->actingAs($teacher);
        $this->get('/students/import')->assertForbidden();
        $this->post('/students/import', [
            'school_id' => $teacher->school_id,
            'file' => UploadedFile::fake()->createWithContent('students.csv', $csv),
        ])->assertForbidden();
        $this->get('/students/import/template')->assertForbidden();

        $principal = User::where('email', 'principal@siswahub.test')->firstOrFail();
        $this->actingAs($principal);
        $this->post('/students/import', [
            'school_id' => $other->id,
            'file' => UploadedFile::fake()->createWithContent('students.csv', $csv),
        ])->assertForbidden();

        $this->post('/students/import', [
            'school_id' => $principal->school_id,
            'file' => UploadedFile::fake()->createWithContent('students.csv', $csv),
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('students', ['full_name' => 'Siswa Terlarang', 'school_id' => $principal->school_id]);
    }

    public function test_missing_required_columns_returns_error_without_saving(): void
    {
        $school = School::where('code', 'NGS')->firstOrFail();
        $csv = "full_name,gender\nSiswa Tanpa Status,male\n";

        $this->post('/students/import', [
            'school_id' => $school->id,
            'file' => UploadedFile::fake()->createWithContent('students.csv', $csv),
        ])->assertRedirect()->assertSessionHas('error');

        $this->assertSame(0, Student::where('full_name', 'Siswa Tanpa Status')->count());
    }
}
