<?php

namespace Tests\Feature;

use App\Models\MedicalPractitioner;
use App\Models\ReferralFacility;
use App\Models\School;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClinicMasterDataTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed();
    }

    private function clinicOfficer(): User
    {
        return User::where('email', 'clinic@siswahub.test')->firstOrFail();
    }

    private function pageProps(string $url): array
    {
        $response = $this->get($url);
        $response->assertOk();

        return $response->viewData('page')['props'] ?? [];
    }

    public function test_clinic_officer_can_create_update_and_delete_practitioner(): void
    {
        $officer = $this->clinicOfficer();
        $this->actingAs($officer);

        $payload = [
            'school_id' => $officer->school_id,
            'branch_id' => $officer->branch_id,
            'name' => 'dr. Baru Sekali',
            'role_type' => 'partner_doctor',
            'specialization' => 'Anak',
            'sip_number' => 'SIP-999-001',
            'partner_hospital_name' => 'RS Baru',
            'is_active' => true,
        ];

        $this->post('/clinic/practitioners', $payload)
            ->assertSessionHasNoErrors()
            ->assertRedirect();
        $this->assertDatabaseHas('medical_practitioners', [
            'school_id' => $officer->school_id,
            'name' => 'dr. Baru Sekali',
            'role_type' => 'partner_doctor',
            'sip_number' => 'SIP-999-001',
        ]);

        $practitioner = MedicalPractitioner::where('name', 'dr. Baru Sekali')->firstOrFail();

        $this->put('/clinic/practitioners/'.$practitioner->id, [
            ...$payload,
            'name' => 'Ns. Baru Diperbarui',
            'role_type' => 'uks_nurse',
            'sip_number' => null,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $practitioner->refresh();
        $this->assertSame('Ns. Baru Diperbarui', $practitioner->name);
        $this->assertSame('uks_nurse', $practitioner->role_type);
        $this->assertNull($practitioner->sip_number);

        $this->delete('/clinic/practitioners/'.$practitioner->id)->assertRedirect();
        $this->assertDatabaseMissing('medical_practitioners', ['id' => $practitioner->id]);
    }

    public function test_clinic_officer_can_create_update_and_delete_facility(): void
    {
        $officer = $this->clinicOfficer();
        $this->actingAs($officer);

        $payload = [
            'school_id' => $officer->school_id,
            'branch_id' => $officer->branch_id,
            'name' => 'Klinik Baru',
            'facility_code' => 'KB-01',
            'address' => 'Jl. Baru No. 3',
            'phone' => '021-777',
            'is_mou_partner' => true,
            'available_services' => ['lab', 'igd'],
        ];

        $this->post('/clinic/facilities', $payload)
            ->assertSessionHasNoErrors()
            ->assertRedirect();
        $this->assertDatabaseHas('referral_facilities', [
            'school_id' => $officer->school_id,
            'name' => 'Klinik Baru',
            'facility_code' => 'KB-01',
        ]);

        $facility = ReferralFacility::where('name', 'Klinik Baru')->firstOrFail();

        $this->put('/clinic/facilities/'.$facility->id, [
            ...$payload,
            'name' => 'Klinik Baru Diperbarui',
            'is_mou_partner' => false,
            'available_services' => ['radiologi'],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $facility->refresh();
        $this->assertSame('Klinik Baru Diperbarui', $facility->name);
        $this->assertFalse($facility->is_mou_partner);
        $this->assertSame(['radiologi'], $facility->available_services);

        $this->delete('/clinic/facilities/'.$facility->id)->assertRedirect();
        $this->assertDatabaseMissing('referral_facilities', ['id' => $facility->id]);
    }

    public function test_partner_doctor_requires_sip_number(): void
    {
        $officer = $this->clinicOfficer();
        $this->actingAs($officer);

        $this->post('/clinic/practitioners', [
            'school_id' => $officer->school_id,
            'name' => 'dr. Tanpa SIP',
            'role_type' => 'partner_doctor',
            'sip_number' => null,
        ])->assertSessionHasErrors('sip_number');

        $this->assertDatabaseMissing('medical_practitioners', ['name' => 'dr. Tanpa SIP']);
    }

    public function test_view_only_user_cannot_create_update_or_delete_master_data(): void
    {
        $teacher = User::where('email', 'teacher@siswahub.test')->firstOrFail();
        $practitioner = MedicalPractitioner::where('school_id', $teacher->school_id)->firstOrFail();
        $facility = ReferralFacility::where('school_id', $teacher->school_id)->firstOrFail();

        $this->actingAs($teacher);

        $this->get('/clinic/practitioners')->assertOk();
        $this->get('/clinic/facilities')->assertOk();

        $this->post('/clinic/practitioners', [
            'school_id' => $teacher->school_id,
            'name' => 'dr. Guru Coba',
            'role_type' => 'uks_nurse',
        ])->assertForbidden();
        $this->assertDatabaseMissing('medical_practitioners', ['name' => 'dr. Guru Coba']);

        $this->put('/clinic/practitioners/'.$practitioner->id, [
            'school_id' => $teacher->school_id,
            'name' => 'Ubah Coba',
            'role_type' => 'partner_doctor',
            'sip_number' => 'SIP-X',
        ])->assertForbidden();
        $this->assertDatabaseMissing('medical_practitioners', ['name' => 'Ubah Coba']);

        $this->delete('/clinic/practitioners/'.$practitioner->id)->assertForbidden();
        $this->assertDatabaseHas('medical_practitioners', ['id' => $practitioner->id]);

        $this->post('/clinic/facilities', [
            'school_id' => $teacher->school_id,
            'name' => 'RS Guru Coba',
            'address' => 'Jl. Coba',
        ])->assertForbidden();
        $this->assertDatabaseMissing('referral_facilities', ['name' => 'RS Guru Coba']);

        $this->put('/clinic/facilities/'.$facility->id, [
            'school_id' => $teacher->school_id,
            'name' => 'RS Ubah Coba',
            'address' => 'Jl. Coba',
        ])->assertForbidden();
        $this->assertDatabaseMissing('referral_facilities', ['name' => 'RS Ubah Coba']);

        $this->delete('/clinic/facilities/'.$facility->id)->assertForbidden();
        $this->assertDatabaseHas('referral_facilities', ['id' => $facility->id]);
    }

    public function test_school_admin_cannot_manage_master_data_in_another_school(): void
    {
        $principal = User::where('email', 'principal@siswahub.test')->firstOrFail();
        $foreignSchool = School::where('id', '!=', $principal->school_id)->firstOrFail();
        $foreignBranch = $foreignSchool->branches()->firstOrFail();
        $foreignPractitioner = MedicalPractitioner::where('school_id', $foreignSchool->id)->firstOrFail();
        $foreignFacility = ReferralFacility::where('school_id', $foreignSchool->id)->firstOrFail();

        $this->actingAs($principal);

        $ownPractitioner = MedicalPractitioner::where('school_id', $principal->school_id)->firstOrFail();
        $ownFacility = ReferralFacility::where('school_id', $principal->school_id)->firstOrFail();

        // Create for another school is blocked.
        $this->post('/clinic/practitioners', [
            'school_id' => $foreignSchool->id,
            'name' => 'dr. Lintas Sekolah',
            'role_type' => 'uks_nurse',
        ])->assertForbidden();
        $this->assertDatabaseMissing('medical_practitioners', ['name' => 'dr. Lintas Sekolah']);

        $this->post('/clinic/facilities', [
            'school_id' => $foreignSchool->id,
            'name' => 'RS Lintas Sekolah',
            'address' => 'Jl. Lintas',
        ])->assertForbidden();
        $this->assertDatabaseMissing('referral_facilities', ['name' => 'RS Lintas Sekolah']);

        // Update and delete of another school's records are blocked.
        $this->put('/clinic/practitioners/'.$foreignPractitioner->id, [
            'school_id' => $foreignSchool->id,
            'name' => 'Ubah Milik Orang Lain',
            'role_type' => 'uks_nurse',
        ])->assertForbidden();
        $this->assertDatabaseMissing('medical_practitioners', ['name' => 'Ubah Milik Orang Lain']);

        $this->delete('/clinic/practitioners/'.$foreignPractitioner->id)->assertForbidden();
        $this->assertDatabaseHas('medical_practitioners', ['id' => $foreignPractitioner->id]);

        $this->put('/clinic/facilities/'.$foreignFacility->id, [
            'school_id' => $foreignSchool->id,
            'name' => 'RS Ubah Milik Orang Lain',
            'address' => 'Jl. Lintas',
        ])->assertForbidden();
        $this->assertDatabaseMissing('referral_facilities', ['name' => 'RS Ubah Milik Orang Lain']);

        $this->delete('/clinic/facilities/'.$foreignFacility->id)->assertForbidden();
        $this->assertDatabaseHas('referral_facilities', ['id' => $foreignFacility->id]);

        // Moving an own record to another school is blocked.
        $this->put('/clinic/practitioners/'.$ownPractitioner->id, [
            'school_id' => $foreignSchool->id,
            'name' => 'Pindah Sekolah',
            'role_type' => 'uks_nurse',
        ])->assertForbidden();
        $this->assertDatabaseMissing('medical_practitioners', ['name' => 'Pindah Sekolah']);

        $this->put('/clinic/facilities/'.$ownFacility->id, [
            'school_id' => $foreignSchool->id,
            'name' => 'RS Pindah Sekolah',
            'address' => 'Jl. Pindah',
        ])->assertForbidden();
        $this->assertDatabaseMissing('referral_facilities', ['name' => 'RS Pindah Sekolah']);

        // A branch from another school is rejected by validation.
        $this->post('/clinic/practitioners', [
            'school_id' => $principal->school_id,
            'branch_id' => $foreignBranch->id,
            'name' => 'dr. Cabang Salah',
            'role_type' => 'uks_nurse',
        ])->assertSessionHasErrors('branch_id');
        $this->assertDatabaseMissing('medical_practitioners', ['name' => 'dr. Cabang Salah']);

        // The list pages only show the principal's own school.
        $practitionerProps = $this->pageProps('/clinic/practitioners');
        $this->assertSame(
            [$principal->school_id],
            collect($practitionerProps['practitioners'])->pluck('school_id')->unique()->values()->all()
        );

        $facilityProps = $this->pageProps('/clinic/facilities');
        $this->assertSame(
            [$principal->school_id],
            collect($facilityProps['facilities'])->pluck('school_id')->unique()->values()->all()
        );
    }
}
