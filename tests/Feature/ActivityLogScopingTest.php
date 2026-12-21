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

    private function makeLog(string $action, ?string $schoolId = null): ActivityLog
    {
        return ActivityLog::create([
            'school_id' => $schoolId,
            'action' => $action,
            'method' => 'POST',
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
}
