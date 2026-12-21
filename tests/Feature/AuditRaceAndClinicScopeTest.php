<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\ClinicReferral;
use App\Models\ClinicVisit;
use App\Models\Employee;
use App\Models\MedicalPractitioner;
use App\Models\Medicine;
use App\Models\MedicineDispense;
use App\Models\ReferralFacility;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuditRaceAndClinicScopeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_render_blueprint_runs_the_scheduler(): void
    {
        $yaml = (string) file_get_contents(base_path('render.yaml'));

        $this->assertStringContainsString('type: cron', $yaml);
        $this->assertStringContainsString('schedule: "* * * * *"', $yaml);
        $this->assertStringContainsString('dockerCommand: php artisan schedule:run', $yaml);

        $entrypoint = (string) file_get_contents(base_path('docker/entrypoint.sh'));
        $this->assertStringContainsString('if [ "$#" -gt 0 ]; then', $entrypoint);
    }

    public function test_dispense_never_takes_more_than_the_available_stock(): void
    {
        $admin = User::where('email', 'admin@siswahub.test')->firstOrFail();
        $visit = ClinicVisit::query()->where('is_finalized', false)->firstOrFail();
        $medicine = Medicine::where('school_id', $visit->school_id)->firstOrFail();
        $medicine->update(['stock' => 2]);

        $this->actingAs($admin);

        // One request takes the last two units.
        $this->post('/clinic/visits/'.$visit->id.'/dispense', [
            'medicine_id' => $medicine->id,
            'quantity' => 2,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(0, $medicine->refresh()->stock);

        // The next request sees empty stock and leaves it at zero.
        $before = MedicineDispense::where('medicine_id', $medicine->id)->count();

        $this->post('/clinic/visits/'.$visit->id.'/dispense', [
            'medicine_id' => $medicine->id,
            'quantity' => 1,
        ])->assertRedirect()->assertSessionHas('error');

        $this->assertSame(0, $medicine->refresh()->stock);
        $this->assertSame($before, MedicineDispense::where('medicine_id', $medicine->id)->count());
    }

    public function test_referral_numbers_increment_and_do_not_reuse_deleted_numbers(): void
    {
        $admin = User::where('email', 'admin@siswahub.test')->firstOrFail();
        $visit = ClinicVisit::query()->firstOrFail();
        $practitioner = MedicalPractitioner::where('school_id', $visit->school_id)
            ->where('role_type', 'partner_doctor')->firstOrFail();
        $facility = ReferralFacility::where('school_id', $visit->school_id)->firstOrFail();

        $payload = [
            'clinic_visit_id' => $visit->id,
            'referral_facility_id' => $facility->id,
            'practitioner_id' => $practitioner->id,
            'referral_type' => 'supporting_exam',
            'clinical_summary' => 'Ringkasan uji nomor rujukan',
            'billing_guarantor' => 'school_foundation',
        ];

        $this->actingAs($admin);

        $idsBefore = ClinicReferral::pluck('id');
        $this->post('/clinic/referrals', $payload)->assertRedirect();
        $first = ClinicReferral::whereNotIn('id', $idsBefore)->firstOrFail();

        $idsBefore = ClinicReferral::pluck('id');
        $this->post('/clinic/referrals', $payload)->assertRedirect();
        $second = ClinicReferral::whereNotIn('id', $idsBefore)->firstOrFail();

        $prefix = 'SR-UKS/'.now()->format('Y/m').'/';
        $number = fn (ClinicReferral $referral): int => (int) substr($referral->referral_number, strlen($prefix));

        $this->assertSame($number($first) + 1, $number($second));

        // After a delete, the next referral still moves forward.
        $first->delete();

        $idsBefore = ClinicReferral::pluck('id');
        $this->post('/clinic/referrals', $payload)->assertRedirect();
        $third = ClinicReferral::whereNotIn('id', $idsBefore)->firstOrFail();

        $this->assertSame($number($second) + 1, $number($third));
    }

    public function test_leave_after_check_in_is_refused_without_a_server_error(): void
    {
        $hr = User::where('email', 'hr@siswahub.test')->firstOrFail();
        $this->actingAs($hr);

        $this->post('/attendance/check-in')->assertRedirect()->assertSessionHasNoErrors();
        $this->post('/attendance/leave', ['status' => 'sick', 'notes' => 'Demam'])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame(1, Attendance::where('user_id', $hr->id)->whereDate('work_date', now()->toDateString())->count());
    }

    public function test_clinic_records_reject_patients_and_referrals_from_another_school(): void
    {
        $principal = User::where('email', 'principal@siswahub.test')->firstOrFail();
        $ownSchool = $principal->school_id;

        $foreignStudent = Student::where('school_id', '!=', $ownSchool)->firstOrFail();
        $foreignEmployee = Employee::where('school_id', '!=', $ownSchool)->firstOrFail();
        $foreignPractitioner = MedicalPractitioner::where('school_id', '!=', $ownSchool)
            ->where('role_type', 'partner_doctor')->firstOrFail();
        $foreignFacility = ReferralFacility::where('school_id', '!=', $ownSchool)->firstOrFail();

        $ownPractitioner = MedicalPractitioner::where('school_id', $ownSchool)
            ->where('role_type', 'partner_doctor')->firstOrFail();
        $ownFacility = ReferralFacility::where('school_id', $ownSchool)->firstOrFail();
        $ownVisit = ClinicVisit::where('school_id', $ownSchool)->firstOrFail();

        $this->actingAs($principal);

        $this->post('/clinic/visits', [
            'school_id' => $ownSchool,
            'patient_type' => 'student',
            'student_id' => $foreignStudent->id,
            'visit_date' => now()->toDateTimeString(),
            'complaint' => 'Lintas sekolah',
            'disposition' => 'returned_to_class',
        ])->assertSessionHasErrors('student_id');
        $this->assertDatabaseMissing('clinic_visits', ['complaint' => 'Lintas sekolah']);

        $this->post('/clinic/visits', [
            'school_id' => $ownSchool,
            'patient_type' => 'student',
            'visit_date' => now()->toDateTimeString(),
            'complaint' => 'Tanpa pasien',
            'disposition' => 'returned_to_class',
        ])->assertSessionHasErrors('student_id');
        $this->assertDatabaseMissing('clinic_visits', ['complaint' => 'Tanpa pasien']);

        $this->post('/clinic/immunizations', [
            'school_id' => $ownSchool,
            'patient_type' => 'student',
            'student_id' => $foreignStudent->id,
            'vaccine_name' => 'Uji lintas',
            'administered_at' => now()->toDateString(),
        ])->assertSessionHasErrors('student_id');
        $this->assertDatabaseMissing('immunizations', ['vaccine_name' => 'Uji lintas']);

        $this->post('/clinic/records', [
            'school_id' => $ownSchool,
            'patient_type' => 'employee',
            'employee_id' => $foreignEmployee->id,
            'blood_type' => 'A',
        ])->assertSessionHasErrors('employee_id');
        $this->assertDatabaseMissing('medical_records', [
            'employee_id' => $foreignEmployee->id,
            'school_id' => $ownSchool,
        ]);

        $payload = [
            'clinic_visit_id' => $ownVisit->id,
            'referral_facility_id' => $ownFacility->id,
            'practitioner_id' => $foreignPractitioner->id,
            'referral_type' => 'supporting_exam',
            'clinical_summary' => 'Uji lintas sekolah',
            'billing_guarantor' => 'school_foundation',
        ];

        $before = ClinicReferral::count();
        $this->post('/clinic/referrals', $payload)->assertStatus(422);

        $this->post('/clinic/referrals', [
            ...$payload,
            'practitioner_id' => $ownPractitioner->id,
            'referral_facility_id' => $foreignFacility->id,
        ])->assertStatus(422);

        $this->assertSame($before, ClinicReferral::count());

        $this->post('/clinic/referrals', [
            ...$payload,
            'practitioner_id' => $ownPractitioner->id,
        ])->assertRedirect();
        $this->assertSame($before + 1, ClinicReferral::count());
    }
}
