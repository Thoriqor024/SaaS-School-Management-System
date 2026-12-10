<?php

namespace Tests\Feature;

use App\Models\School;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PpdbCsrfRecoveryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_guest_cannot_read_a_csrf_token(): void
    {
        $this->get('/csrf-token')->assertRedirect('/login');
    }

    public function test_signed_in_user_gets_the_current_session_token(): void
    {
        $admin = User::where('email', 'admin@siswahub.test')->firstOrFail();

        $this->actingAs($admin)
            ->getJson('/csrf-token')
            ->assertOk()
            ->assertJsonPath('token', csrf_token());
    }

    public function test_bulk_save_returns_to_the_page_the_user_came_from(): void
    {
        $admin = User::where('email', 'admin@siswahub.test')->firstOrFail();
        $school = School::orderBy('code')->firstOrFail();

        $this->actingAs($admin)
            ->from('/ppdb/targets/discover?level=smp')
            ->post('/ppdb/targets/bulk', [
                'school_id' => $school->id,
                // No master-data row matches, so the request only redirects back.
                'npsn' => ['00000000'],
            ])
            ->assertRedirect('/ppdb/targets/discover?level=smp');
    }

    public function test_bulk_save_ignores_a_referer_from_another_site(): void
    {
        $admin = User::where('email', 'admin@siswahub.test')->firstOrFail();
        $school = School::orderBy('code')->firstOrFail();

        $this->actingAs($admin)
            ->withHeader('referer', 'https://evil.example/phish')
            ->post('/ppdb/targets/bulk', [
                'school_id' => $school->id,
                'npsn' => ['00000000'],
            ])
            ->assertRedirect('/ppdb/targets');
    }

    public function test_bulk_save_rejects_a_protocol_relative_referer(): void
    {
        $admin = User::where('email', 'admin@siswahub.test')->firstOrFail();
        $school = School::orderBy('code')->firstOrFail();

        $this->actingAs($admin)
            ->withHeader('referer', 'https://evil.example//evil.example/phish')
            ->post('/ppdb/targets/bulk', [
                'school_id' => $school->id,
                'npsn' => ['00000000'],
            ])
            ->assertRedirect('/ppdb/targets');
    }
}
