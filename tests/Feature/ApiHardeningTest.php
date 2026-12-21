<?php

namespace Tests\Feature;

use App\Models\School;
use App\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiHardeningTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'test-integration-key';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        config(['services.integration.key' => self::KEY]);
    }

    private function api()
    {
        return $this->withHeaders(['X-API-Key' => self::KEY]);
    }

    public function test_list_endpoints_validate_per_page_and_filters(): void
    {
        $invalid = [
            '/api/v1/students?per_page=500',
            '/api/v1/employees?per_page=500',
            '/api/v1/employees?per_page=0',
            '/api/v1/employees?school_id=not-a-uuid',
            '/api/v1/employees?updated_since=not-a-date',
            '/api/v1/assets?per_page=abc',
            '/api/v1/assets?branch_id=not-a-uuid',
            '/api/v1/library/loans?per_page=1000',
            '/api/v1/library/loans?status=anything',
            '/api/v1/clinic/visits?per_page=-1',
            '/api/v1/clinic/visits?from=not-a-date',
            '/api/v1/attendance?per_page=500',
            '/api/v1/attendance?from=not-a-date',
        ];

        foreach ($invalid as $uri) {
            $this->api()->getJson($uri)->assertStatus(422);
        }
    }

    public function test_api_requests_are_throttled(): void
    {
        for ($i = 0; $i < 60; $i++) {
            $this->api()->getJson('/api/v1/schools')->assertOk();
        }

        $this->api()->getJson('/api/v1/schools')->assertStatus(429);
    }

    public function test_api_mutations_are_written_to_activity_log(): void
    {
        $school = School::orderBy('code')->firstOrFail();

        $created = $this->api()->postJson('/api/v1/students', [
            'school_id' => $school->id,
            'full_name' => 'API Logged Student',
            'gender' => 'female',
            'status' => 'active',
            'nisn' => 'LOG-'.now()->timestamp,
        ])->assertCreated()->json('data');

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => null,
            'school_id' => $school->id,
            'action' => 'api/v1/students',
            'method' => 'POST',
        ]);

        $before = \App\Models\ActivityLog::count();
        $this->api()->getJson('/api/v1/students')->assertOk();
        $this->api()->postJson('/api/v1/students', [])->assertStatus(422);
        $this->assertSame($before, \App\Models\ActivityLog::count());

        $this->api()->deleteJson('/api/v1/students/'.$created['id'])->assertNoContent();
        $this->assertDatabaseHas('activity_logs', [
            'action' => 'api/v1/students/'.$created['id'],
            'method' => 'DELETE',
            'subject_type' => Student::class,
            'subject_id' => $created['id'],
            'school_id' => $school->id,
        ]);
    }
}
