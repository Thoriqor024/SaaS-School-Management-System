<?php

namespace Tests\Feature;

use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ImmunizationAlertTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function clinicOfficer(): User
    {
        return User::where('email', 'clinic@siswahub.test')->firstOrFail();
    }

    private function createImmunization(User $user, array $overrides = []): void
    {
        $student = Student::where('school_id', $user->school_id)->firstOrFail();

        $this->actingAs($user)->post('/clinic/immunizations', [
            'school_id' => $user->school_id,
            'patient_type' => 'student',
            'student_id' => $student->id,
            'vaccine_name' => 'Hepatitis B',
            'dose_number' => 1,
            'administered_at' => now()->subMonth()->toDateString(),
            'next_due_date' => now()->addDays(10)->toDateString(),
            ...$overrides,
        ])->assertSessionHasNoErrors()->assertRedirect();
    }

    private function dueAlerts(User $officer): int
    {
        return $officer->unreadNotifications->filter(
            fn ($notification) => str_starts_with($notification->data['alert_key'] ?? '', 'immunization:due:')
        )->count();
    }

    public function test_due_immunization_creates_one_alert_for_the_school_clinic_officer(): void
    {
        $officer = $this->clinicOfficer();
        $this->createImmunization($officer);

        $this->artisan('alerts:generate')->assertSuccessful();
        $this->assertSame(1, $this->dueAlerts($officer));

        // Running the command again must not duplicate the unread alert.
        $this->artisan('alerts:generate')->assertSuccessful();
        $this->assertSame(1, $this->dueAlerts($officer));

        $alert = $officer->unreadNotifications
            ->first(fn ($notification) => str_starts_with($notification->data['alert_key'] ?? '', 'immunization:due:'));
        $this->assertStringContainsString('Hepatitis B', $alert->data['body']);
        $this->assertSame('/clinic/immunizations', $alert->data['url']);
    }

    public function test_immunization_far_in_the_future_does_not_alert(): void
    {
        $officer = $this->clinicOfficer();
        $this->createImmunization($officer, ['next_due_date' => now()->addDays(60)->toDateString()]);

        $this->artisan('alerts:generate')->assertSuccessful();

        $this->assertSame(0, $this->dueAlerts($officer));
    }

    public function test_immunization_alert_is_skipped_when_a_later_dose_was_recorded(): void
    {
        $officer = $this->clinicOfficer();
        $this->createImmunization($officer);

        // A follow-up dose without its own next due date.
        $this->createImmunization($officer, [
            'dose_number' => 2,
            'administered_at' => now()->subDay()->toDateString(),
            'next_due_date' => null,
        ]);

        $this->artisan('alerts:generate')->assertSuccessful();

        $this->assertSame(0, $this->dueAlerts($officer));
    }

    public function test_clinic_officer_does_not_receive_alert_for_another_school(): void
    {
        $officer = $this->clinicOfficer();
        $otherSchoolAdmin = User::where('email', 'admin@siswahub.test')->firstOrFail();

        $foreignStudent = Student::where('school_id', '!=', $officer->school_id)->firstOrFail();
        $this->actingAs($otherSchoolAdmin)->post('/clinic/immunizations', [
            'school_id' => $foreignStudent->school_id,
            'patient_type' => 'student',
            'student_id' => $foreignStudent->id,
            'vaccine_name' => 'Campak',
            'dose_number' => 1,
            'administered_at' => now()->subMonth()->toDateString(),
            'next_due_date' => now()->addDays(5)->toDateString(),
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->artisan('alerts:generate')->assertSuccessful();

        $this->assertSame(0, $this->dueAlerts($officer));
        // Super admin has group scope, so it sees the alert for every school.
        $this->assertSame(1, $this->dueAlerts($otherSchoolAdmin));
    }
}
