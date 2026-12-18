<?php

namespace Tests\Feature;

use App\Models\ClinicReferral;
use App\Models\ClinicVisit;
use App\Models\MedicalPractitioner;
use App\Models\ReferralFacility;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClinicReferralTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_finalized_visit_cannot_be_edited_or_deleted(): void
    {
        $admin = User::where('email', 'admin@siswahub.test')->firstOrFail();
        $this->actingAs($admin);

        $visit = ClinicVisit::query()->firstOrFail();
        $visit->update(['is_finalized' => true, 'finalized_at' => now()]);

        $this->put('/clinic/visits/'.$visit->id, [
            'school_id' => $visit->school_id,
            'patient_type' => $visit->patient_type,
            'visit_date' => now()->toDateTimeString(),
            'complaint' => 'changed',
            'disposition' => 'returned_to_class',
        ])->assertStatus(403);

        $this->delete('/clinic/visits/'.$visit->id)->assertStatus(403);
    }

    public function test_referral_requires_partner_doctor_with_sip(): void
    {
        $admin = User::where('email', 'admin@siswahub.test')->firstOrFail();
        $this->actingAs($admin);

        $visit = ClinicVisit::query()->firstOrFail();
        $nurse = MedicalPractitioner::query()->where('role_type', 'uks_nurse')->firstOrFail();
        $facility = ReferralFacility::query()->firstOrFail();

        $this->post('/clinic/referrals', [
            'clinic_visit_id' => $visit->id,
            'referral_facility_id' => $facility->id,
            'practitioner_id' => $nurse->id,
            'referral_type' => 'supporting_exam',
            'clinical_summary' => 'Ringkasan',
            'billing_guarantor' => 'school_foundation',
        ])->assertStatus(422);
    }

    public function test_referral_pdf_and_verify_page_are_accessible(): void
    {
        $admin = User::where('email', 'admin@siswahub.test')->firstOrFail();
        $this->actingAs($admin);

        $referral = ClinicReferral::query()->firstOrFail();

        $this->get('/clinic/referrals/'.$referral->id.'/pdf')->assertOk();
        $this->get('/verify/referral/'.$referral->id)->assertOk()->assertSee($referral->referral_number);
    }

    public function test_teacher_does_not_see_clinical_data_in_visits(): void
    {
        $teacher = User::where('email', 'teacher@siswahub.test')->firstOrFail();
        $this->actingAs($teacher);

        $visit = ClinicVisit::query()->firstOrFail();
        $visit->update(['diagnosis' => 'SECRET-DIAGNOSIS', 'subjective' => 'SECRET-SUBJECTIVE']);

        $response = $this->get('/clinic/visits');
        $response->assertOk();
        $response->assertDontSee('SECRET-DIAGNOSIS');
        $response->assertDontSee('SECRET-SUBJECTIVE');
    }
}
