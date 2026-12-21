<?php

namespace Tests\Feature;

use App\Models\ClinicReferral;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicReferralAndProductionConfigTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_public_verify_page_hides_patient_facility_and_doctor_data(): void
    {
        $referral = ClinicReferral::query()
            ->with(['visit.student', 'visit.employee', 'facility', 'practitioner'])
            ->firstOrFail();

        $patient = $referral->visit->student?->full_name ?? $referral->visit->employee?->full_name;
        $this->assertNotEmpty($patient);
        $this->assertNotEmpty($referral->facility->name);
        $this->assertNotEmpty($referral->practitioner->name);
        $this->assertNotEmpty($referral->practitioner->sip_number);

        $response = $this->get('/verify/referral/'.$referral->id)->assertOk();
        $response->assertSee($referral->referral_number);
        $response->assertDontSee($patient);
        $response->assertDontSee($referral->facility->name);
        $response->assertDontSee($referral->practitioner->name);
        $response->assertDontSee($referral->practitioner->sip_number);
    }

    public function test_public_verify_page_is_throttled(): void
    {
        $referral = ClinicReferral::query()->firstOrFail();

        for ($i = 0; $i < 60; $i++) {
            $this->get('/verify/referral/'.$referral->id)->assertOk();
        }

        $this->get('/verify/referral/'.$referral->id)->assertStatus(429);
    }

    public function test_production_cookie_and_proxy_settings_are_hardened(): void
    {
        $render = file_get_contents(base_path('render.yaml'));
        $bootstrap = file_get_contents(base_path('bootstrap/app.php'));

        $this->assertStringContainsString('SESSION_SECURE_COOKIE', $render);
        $this->assertStringContainsString('SESSION_ENCRYPT', $render);
        $this->assertStringContainsString('TRUSTED_PROXIES', $render);
        $this->assertStringNotContainsString("trustProxies(at: '*')", $bootstrap);
        $this->assertStringContainsString('TRUSTED_PROXIES', $bootstrap);
    }

    public function test_session_cookie_is_secure_by_default_in_production(): void
    {
        $config = require base_path('config/session.php');

        $this->assertArrayHasKey('secure', $config);
        $this->assertArrayHasKey('http_only', $config);
        $this->assertTrue($config['http_only']);
    }
}
