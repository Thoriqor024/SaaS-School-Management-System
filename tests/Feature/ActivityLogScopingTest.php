<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Role;
use App\Models\School;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ActivityLogScopingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function makeLog(string $action, ?string $schoolId = null, string $method = 'POST', ?User $user = null): ActivityLog
    {
        return ActivityLog::create([
            'user_id' => $user?->id,
            'school_id' => $schoolId,
            'action' => $action,
            'method' => $method,
            'url' => 'http://localhost/test',
        ]);
    }

    private function logActions(string $url): array
    {
        $response = $this->get($url);
        $response->assertOk();

        $logs = $response->viewData('page')['props']['logs']['data'] ?? [];

        return array_column($logs, 'action');
    }

    public function test_school_admin_only_sees_activity_logs_from_its_own_school(): void
    {
        $principal = User::where('email', 'principal@siswahub.test')->firstOrFail();
        $ownSchool = $principal->school_id;
        $foreignSchool = School::where('id', '!=', $ownSchool)->firstOrFail();

        $this->makeLog('own-school-action', $ownSchool);
        $this->makeLog('foreign-school-action', $foreignSchool->id);
        $this->makeLog('system-action', null);

        $this->actingAs($principal);

        $actions = $this->logActions('/settings/activity-logs');

        $this->assertContains('own-school-action', $actions);
        $this->assertNotContains('foreign-school-action', $actions);
        $this->assertNotContains('system-action', $actions);
    }

    public function test_super_admin_sees_activity_logs_from_every_school(): void
    {
        $admin = User::where('email', 'admin@siswahub.test')->firstOrFail();
        $schoolIds = School::pluck('id');

        $this->makeLog('first-school-action', $schoolIds->first());
        $this->makeLog('second-school-action', $schoolIds->last());
        $this->makeLog('system-action', null);

        $this->actingAs($admin);

        $actions = $this->logActions('/settings/activity-logs');

        $this->assertContains('first-school-action', $actions);
        $this->assertContains('second-school-action', $actions);
        $this->assertContains('system-action', $actions);
    }

    public function test_non_super_admin_without_a_school_sees_no_activity_logs(): void
    {
        $role = Role::where('slug', 'school_admin')->firstOrFail();
        $account = User::create([
            'name' => 'Unassigned Admin',
            'email' => 'unassigned-logs@siswahub.test',
            'password' => Hash::make('password'),
            'school_id' => null,
            'branch_id' => null,
            'is_active' => true,
        ]);
        $account->roles()->sync([$role->id]);

        $this->makeLog('any-action', School::firstOrFail()->id);

        $this->actingAs($account);

        $this->assertSame([], $this->logActions('/settings/activity-logs'));
    }

    public function test_activity_logs_can_be_filtered_by_search_user_method_and_date(): void
    {
        $admin = User::where('email', 'admin@siswahub.test')->firstOrFail();
        $principal = User::where('email', 'principal@siswahub.test')->firstOrFail();
        $schoolId = $principal->school_id;

        $this->makeLog('students.store', $schoolId, 'POST', $principal);
        $this->makeLog('students.destroy', $schoolId, 'DELETE', $admin);
        $old = $this->makeLog('old.students.store', $schoolId, 'POST', $principal);
        $old->forceFill(['created_at' => now()->subDays(10)])->save();

        $this->actingAs($admin);

        $search = $this->get('/settings/activity-logs?search=destroy')->assertOk()->viewData('page')['props'];
        $this->assertSame(['students.destroy'], array_column($search['logs']['data'], 'action'));

        $userFilter = $this->get('/settings/activity-logs?user_id='.$admin->id)->assertOk()->viewData('page')['props'];
        $actions = array_column($userFilter['logs']['data'], 'action');
        $this->assertContains('students.destroy', $actions);
        $this->assertNotContains('students.store', $actions);

        $methodFilter = $this->get('/settings/activity-logs?method=DELETE')->assertOk()->viewData('page')['props'];
        $this->assertSame(['students.destroy'], array_column($methodFilter['logs']['data'], 'action'));

        $from = now()->subDays(5)->toDateString();
        $dateFilter = $this->get('/settings/activity-logs?from='.$from)->assertOk()->viewData('page')['props'];
        $dateActions = array_column($dateFilter['logs']['data'], 'action');
        $this->assertNotContains('old.students.store', $dateActions);
        $this->assertContains('students.store', $dateActions);
    }

    public function test_activity_log_export_respects_filters_and_school_scope(): void
    {
        $principal = User::where('email', 'principal@siswahub.test')->firstOrFail();
        $foreignSchool = School::where('id', '!=', $principal->school_id)->firstOrFail();

        $this->makeLog('own-export-action', $principal->school_id, 'POST', $principal);
        $this->makeLog('foreign-export-action', $foreignSchool->id, 'POST', $principal);

        $this->actingAs($principal);

        $body = $this->get('/settings/activity-logs/export')->assertOk()->streamedContent();
        $this->assertStringContainsString('Waktu', $body);
        $this->assertStringContainsString('own-export-action', $body);
        $this->assertStringNotContainsString('foreign-export-action', $body);

        $filtered = $this->get('/settings/activity-logs/export?search=own-export')->assertOk()->streamedContent();
        $this->assertStringContainsString('own-export-action', $filtered);
    }

    public function test_activity_prune_command_deletes_only_old_logs(): void
    {
        $old = $this->makeLog('old-log');
        $old->forceFill(['created_at' => now()->subDays(120)])->save();
        $recent = $this->makeLog('recent-log');

        $this->artisan('activity:prune --days=90')->assertSuccessful();

        $this->assertDatabaseMissing('activity_logs', ['id' => $old->id]);
        $this->assertDatabaseHas('activity_logs', ['id' => $recent->id]);
    }
}
