<?php

namespace Tests\Feature;

use App\Models\ClinicReferral;
use App\Models\ClinicVisit;
use App\Models\Employee;
use App\Models\MedicalRecord;
use App\Models\Student;
use App\Models\User;
use App\Support\BackupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AuditSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Storage::fake('public');
    }

    public function test_backup_routes_are_limited_to_super_admin(): void
    {
        Storage::fake('local');

        foreach (['principal@siswahub.test', 'hr@siswahub.test'] as $email) {
            $user = User::where('email', $email)->firstOrFail();
            $this->actingAs($user);

            $this->get('/settings/backup')->assertForbidden();
            $this->post('/settings/backup')->assertForbidden();
            $this->get('/settings/backup/siswahub-backup-20260101-000000.zip/download')->assertForbidden();
            $this->delete('/settings/backup/siswahub-backup-20260101-000000.zip')->assertForbidden();
            $this->post('/settings/backup/restore', [])->assertForbidden();
        }

        $this->assertCount(0, (new BackupService())->backups());
    }

    public function test_media_files_require_login_and_sensitive_folders_are_guarded(): void
    {
        Storage::disk('public')->put('photos/system/logo.png', 'logo-bytes');
        Storage::disk('public')->put('photos/students/student.jpg', 'photo-bytes');
        Storage::disk('public')->put('reports/report-1/secret.pdf', 'secret-bytes');
        Storage::disk('public')->put('clinic-results/result.pdf', 'result-bytes');

        // Branding stays public for the login screen.
        $this->get('/media/photos/system/logo.png')->assertOk();

        // Personal photos need a signed-in account.
        $this->get('/media/photos/students/student.jpg')->assertRedirect('/login');

        $teacher = User::where('email', 'teacher@siswahub.test')->firstOrFail();
        $this->actingAs($teacher)->get('/media/photos/students/student.jpg')->assertOk();

        // Staff report attachments use their own authorized route.
        $this->actingAs($teacher)->get('/media/reports/report-1/secret.pdf')->assertNotFound();

        $referral = ClinicReferral::firstOrFail();
        $referral->forceFill(['result_attachment_path' => 'clinic-results/result.pdf'])->save();

        $cafeteria = User::where('email', 'cafeteria@siswahub.test')->firstOrFail();
        $this->actingAs($cafeteria)->get('/media/clinic-results/result.pdf')->assertForbidden();

        $clinic = User::where('email', 'clinic@siswahub.test')->firstOrFail();
        $referral->forceFill(['school_id' => $clinic->school_id])->save();
        $this->actingAs($clinic)->get('/media/clinic-results/result.pdf')->assertOk();
    }

    public function test_clinical_data_is_hidden_from_users_without_clinic_permission(): void
    {
        $hr = User::where('email', 'hr@siswahub.test')->firstOrFail();
        $schoolId = $hr->school_id;

        $student = Student::where('school_id', $schoolId)->firstOrFail();
        MedicalRecord::updateOrCreate(
            ['patient_type' => 'student', 'student_id' => $student->id],
            [
                'school_id' => $schoolId,
                'allergies' => 'Debu uji',
                'chronic_conditions' => 'Asma uji',
            ],
        );
        ClinicVisit::create([
            'school_id' => $schoolId,
            'patient_type' => 'student',
            'student_id' => $student->id,
            'visit_date' => now()->addDay(),
            'complaint' => 'Keluhan rahasia uji',
            'diagnosis' => 'Diagnosis rahasia uji',
            'disposition' => 'returned_to_class',
        ]);

        $employee = Employee::where('school_id', $schoolId)->firstOrFail();
        MedicalRecord::updateOrCreate(
            ['patient_type' => 'employee', 'employee_id' => $employee->id],
            [
                'school_id' => $schoolId,
                'allergies' => 'Alergi pegawai uji',
                'chronic_conditions' => 'Hipertensi uji',
            ],
        );

        // HR has dashboard, student, employee, and report access but no clinic permission.
        $this->actingAs($hr);

        $dashboard = $this->get('/')->assertOk()->viewData('page')['props'];
        $this->assertSame([], $dashboard['recentVisits']);
        $this->assertStringNotContainsString('Keluhan rahasia uji', json_encode($dashboard));

        $reports = $this->get('/reports')->assertOk()->viewData('page')['props'];
        $this->assertFalse($reports['canViewClinic']);
        $this->assertFalse($reports['canManageClinic']);
        $this->assertSame([], $reports['clinicByDisposition']);
        $this->assertSame([], $reports['topComplaints']);
        $this->assertStringNotContainsString('Keluhan rahasia uji', json_encode($reports));

        $studentProps = $this->get('/students/'.$student->id)->assertOk()->viewData('page')['props'];
        $this->assertNull($studentProps['student']['medical_record']);
        $this->assertSame([], $studentProps['visits']);
        $this->assertStringNotContainsString('Debu uji', json_encode($studentProps));
        $this->assertStringNotContainsString('Keluhan rahasia uji', json_encode($studentProps));

        $employeeProps = $this->get('/employees/'.$employee->id)->assertOk()->viewData('page')['props'];
        $this->assertNull($employeeProps['employee']['medical_record']);
        $this->assertSame([], $employeeProps['visits']);
        $this->assertStringNotContainsString('Alergi pegawai uji', json_encode($employeeProps));

        // A user with clinic.view (read-only) but without clinic.manage still
        // gets no complaints, diagnoses, or medical records.
        $teacher = User::where('email', 'teacher@siswahub.test')->firstOrFail();
        $teacher->roles()->first()->permissions()->syncWithoutDetaching(
            [\App\Models\Permission::where('slug', 'reports.view')->value('id')]
        );
        $teacher->unsetRelation('roles');
        $this->actingAs($teacher);

        $dashboard = $this->get('/')->assertOk()->viewData('page')['props'];
        $this->assertNotEmpty($dashboard['recentVisits']);
        foreach ($dashboard['recentVisits'] as $visit) {
            $this->assertNull($visit['complaint']);
        }
        $this->assertStringNotContainsString('Keluhan rahasia uji', json_encode($dashboard));

        $reports = $this->get('/reports')->assertOk()->viewData('page')['props'];
        $this->assertTrue($reports['canViewClinic']);
        $this->assertFalse($reports['canManageClinic']);
        $this->assertNotEmpty($reports['clinicByDisposition']);
        $this->assertSame([], $reports['topComplaints']);
        $this->assertStringNotContainsString('Keluhan rahasia uji', json_encode($reports));

        $studentProps = $this->get('/students/'.$student->id)->assertOk()->viewData('page')['props'];
        $this->assertNull($studentProps['student']['medical_record']);
        $this->assertNotEmpty($studentProps['visits']);
        foreach ($studentProps['visits'] as $visit) {
            $this->assertNull($visit['complaint']);
            $this->assertNull($visit['diagnosis']);
        }

        // Clinic staff still see the full clinical record.
        $clinic = User::where('email', 'clinic@siswahub.test')->firstOrFail();
        $this->actingAs($clinic);

        $dashboard = $this->get('/')->assertOk()->viewData('page')['props'];
        $this->assertSame('Keluhan rahasia uji', $dashboard['recentVisits'][0]['complaint']);

        $studentProps = $this->get('/students/'.$student->id)->assertOk()->viewData('page')['props'];
        $this->assertSame('Debu uji', $studentProps['student']['medical_record']['allergies']);
        $this->assertSame('Keluhan rahasia uji', $studentProps['visits'][0]['complaint']);

        $reports = $this->get('/reports')->assertOk()->viewData('page')['props'];
        $this->assertTrue($reports['canManageClinic']);
        $this->assertNotEmpty($reports['topComplaints']);
    }

    public function test_login_is_rate_limited_after_five_failed_attempts(): void
    {
        $teacher = User::where('email', 'teacher@siswahub.test')->firstOrFail();

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post('/login', [
                'email' => $teacher->email,
                'password' => 'wrong-password',
            ])->assertSessionHasErrors(['email' => 'Email atau kata sandi tidak cocok.']);
        }

        $this->post('/login', [
            'email' => $teacher->email,
            'password' => 'password',
        ])->assertStatus(429);

        $this->assertGuest();
    }
}
