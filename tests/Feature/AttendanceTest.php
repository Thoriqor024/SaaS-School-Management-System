<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttendanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        // The sample seeder fills past days; these tests start from a clean table.
        Attendance::query()->delete();
    }

    private function user(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    public function test_included_account_can_check_in_and_out(): void
    {
        $hr = $this->user('hr@siswahub.test');
        $this->actingAs($hr);

        $this->post('/attendance/check-in')->assertRedirect()->assertSessionHasNoErrors();

        $row = Attendance::where('user_id', $hr->id)->firstOrFail();
        $this->assertNotNull($row->check_in_at);
        $this->assertNull($row->check_out_at);
        $this->assertContains($row->status, ['present', 'late']);
        $this->assertSame(now()->toDateString(), $row->work_date->toDateString());

        $this->post('/attendance/check-out')->assertRedirect()->assertSessionHasNoErrors();

        $this->assertNotNull($row->refresh()->check_out_at);
        $this->assertTrue($row->isComplete());
    }

    public function test_second_check_in_on_the_same_day_is_refused(): void
    {
        $hr = $this->user('hr@siswahub.test');
        $this->actingAs($hr);

        $this->post('/attendance/check-in')->assertRedirect();
        $this->post('/attendance/check-in')->assertRedirect()->assertSessionHas('error');

        $this->assertSame(1, Attendance::where('user_id', $hr->id)->count());
    }

    public function test_check_out_is_refused_after_twenty_four_hours(): void
    {
        $hr = $this->user('hr@siswahub.test');
        $this->actingAs($hr);

        Attendance::create([
            'user_id' => $hr->id,
            'work_date' => now()->subDay()->toDateString(),
            'status' => 'present',
            'check_in_at' => now()->subHours(25),
            'source' => 'self',
        ]);

        $this->post('/attendance/check-out')->assertRedirect()->assertSessionHas('error');

        $this->assertNull(Attendance::where('user_id', $hr->id)->firstOrFail()->check_out_at);
    }

    public function test_teacher_and_super_admin_are_excluded(): void
    {
        foreach (['teacher@siswahub.test', 'admin@siswahub.test'] as $email) {
            $this->actingAs($this->user($email));

            $this->get('/attendance/me')->assertForbidden();
            $this->post('/attendance/check-in')->assertForbidden();
            $this->post('/attendance/leave', ['status' => 'sick', 'notes' => 'Demam'])->assertForbidden();
        }

        $this->assertSame(0, Attendance::count());
    }

    public function test_leave_needs_a_note_and_has_no_times(): void
    {
        $hr = $this->user('hr@siswahub.test');
        $this->actingAs($hr);

        $this->post('/attendance/leave', ['status' => 'sick', 'notes' => ''])
            ->assertSessionHasErrors(['notes']);

        $this->assertSame(0, Attendance::count());

        $this->post('/attendance/leave', ['status' => 'sick', 'notes' => 'Demam tinggi'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $row = Attendance::where('user_id', $hr->id)->firstOrFail();
        $this->assertSame('sick', $row->status);
        $this->assertNull($row->check_in_at);
        $this->assertNull($row->check_out_at);
        $this->assertSame('Demam tinggi', $row->notes);
    }

    public function test_a_missing_day_never_creates_an_absent_row(): void
    {
        $hr = $this->user('hr@siswahub.test');
        $this->actingAs($hr);

        $this->get('/attendance/me')->assertOk();

        $this->assertSame(0, Attendance::query()->where('status', 'absent')->count());
        $this->assertSame(0, Attendance::count());
    }

    public function test_owner_can_fix_times_but_another_account_cannot(): void
    {
        $hr = $this->user('hr@siswahub.test');
        $this->actingAs($hr);

        $this->post('/attendance/check-in')->assertRedirect();
        $row = Attendance::where('user_id', $hr->id)->firstOrFail();

        $this->put('/attendance/'.$row->id, [
            'check_in_at' => now()->subHours(2)->toDateTimeString(),
            'check_out_at' => now()->subHour()->toDateTimeString(),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $row->refresh();
        $this->assertTrue($row->isComplete());
        $this->assertSame(60, (int) $row->check_in_at->diffInMinutes($row->check_out_at));

        $this->actingAs($this->user('principal@siswahub.test'));
        $this->put('/attendance/'.$row->id, [
            'check_in_at' => now()->subHours(3)->toDateTimeString(),
        ])->assertForbidden();
    }

    public function test_sample_attendance_is_seeded_without_today(): void
    {
        $this->seed(\Database\Seeders\AttendanceSeeder::class);

        $this->assertGreaterThan(0, Attendance::count());
        $this->assertSame(0, Attendance::query()->whereDate('work_date', now()->toDateString())->count());
        $this->assertSame(0, Attendance::query()->where('status', 'absent')->count());
    }

    public function test_reports_include_the_attendance_trend_and_status_recap(): void
    {
        $hr = $this->user('hr@siswahub.test');
        Attendance::create([
            'user_id' => $hr->id,
            'school_id' => $hr->school_id,
            'branch_id' => $hr->branch_id,
            'work_date' => now()->subDay()->toDateString(),
            'status' => 'late',
            'check_in_at' => now()->subDay()->setTime(8, 15),
            'late_minutes' => 15,
            'source' => 'self',
        ]);

        $this->actingAs($this->user('admin@siswahub.test'));
        $props = $this->get('/reports')->assertOk()->viewData('page')['props'];

        $this->assertCount(7, $props['attendanceTrend']);
        $this->assertSame(1, collect($props['attendanceTrend'])->sum('late'));
        $this->assertSame('Terlambat', collect($props['attendanceByStatus'])->firstWhere('status', 'late')['label']);

        $this->get('/reports/export?format=csv')->assertOk();
        $this->get('/reports/export?format=pdf')->assertOk();
    }

    public function test_employee_profile_shows_linked_attendance_history(): void
    {
        $hr = $this->user('hr@siswahub.test');
        $employee = \App\Models\Employee::where('type', 'staff')->firstOrFail();
        $hr->update(['employee_id' => $employee->id]);

        Attendance::create([
            'user_id' => $hr->id,
            'employee_id' => $employee->id,
            'school_id' => $hr->school_id,
            'work_date' => now()->subDay()->toDateString(),
            'status' => 'present',
            'check_in_at' => now()->subDay()->setTime(7, 50),
            'check_out_at' => now()->subDay()->setTime(16, 5),
            'source' => 'self',
        ]);

        $this->actingAs($this->user('admin@siswahub.test'));
        $props = $this->get('/employees/'.$employee->id)->assertOk()->viewData('page')['props'];

        $this->assertCount(1, $props['attendance']);
        $this->assertSame('present', $props['attendance'][0]['status']);
    }

    public function test_dashboard_shows_today_attendance_and_the_seven_day_trend(): void
    {
        $hr = $this->user('hr@siswahub.test');
        $this->actingAs($hr);

        $this->post('/attendance/check-in')->assertRedirect();

        $props = $this->get('/')->assertOk()->viewData('page')['props'];

        $this->assertSame(1, $props['stats']['attendance']['recorded']);
        $this->assertGreaterThanOrEqual(1, $props['stats']['attendance']['required']);
        // The check-in is either on time or late, depending on the clock.
        $this->assertSame(1, $props['stats']['attendance']['present'] + $props['stats']['attendance']['late']);

        $trend = collect($props['attendanceTrend']);
        $this->assertCount(7, $trend);
        $this->assertSame(now()->toDateString(), $trend->last()['date']);
        $this->assertSame(1, $trend->last()['recorded']);
    }

    public function test_recap_needs_the_view_permission_and_lists_recorded_rows_only(): void
    {
        $hr = $this->user('hr@siswahub.test');
        $this->actingAs($hr);
        $this->post('/attendance/check-in')->assertRedirect();

        $this->get('/attendance')->assertOk()->assertSee($hr->name);

        $this->actingAs($this->user('cafeteria@siswahub.test'));
        $this->get('/attendance')->assertForbidden();
    }
}
