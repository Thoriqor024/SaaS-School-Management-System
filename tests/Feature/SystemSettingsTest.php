<?php

namespace Tests\Feature;

use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SystemSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Storage::fake('public');
    }

    private function admin(): User
    {
        return User::where('email', 'admin@siswahub.test')->firstOrFail();
    }

    private function fakeImage(string $name): UploadedFile
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');

        return UploadedFile::fake()->createWithContent($name, $png);
    }

    public function test_system_settings_page_renders_for_admin(): void
    {
        $this->actingAs($this->admin());

        $response = $this->get('/settings/system')->assertOk();

        $this->assertSame('Settings/System', $response->viewData('page')['component']);
        $this->assertSame('SiswaHub', $response->viewData('page')['props']['settings']['system_name']);
    }

    public function test_system_settings_can_be_saved(): void
    {
        $this->actingAs($this->admin());

        $this->put('/settings/system', [
            'system_name' => 'School Hub Pro',
            'academic_year' => '2026/2027',
            'employee_types' => 'teacher, staff, general',
            'seo_title' => 'School Hub',
            'seo_description' => 'School management system',
            'seo_keywords' => 'school, students',
        ])->assertRedirect();

        $settings = SystemSetting::current();
        $this->assertSame('School Hub Pro', $settings->system_name);
        $this->assertSame('2026/2027', $settings->academic_year);
        $this->assertSame(['teacher', 'staff', 'general'], $settings->employee_types);
        $this->assertSame('School Hub', $settings->seo_title);
    }

    public function test_system_settings_validation_fails_without_name(): void
    {
        $this->actingAs($this->admin());

        $this->put('/settings/system', [
            'system_name' => '',
        ])->assertSessionHasErrors(['system_name']);

        $this->assertSame('SiswaHub', SystemSetting::current()->system_name);
    }

    public function test_logo_and_favicon_uploads_are_stored(): void
    {
        $this->actingAs($this->admin());

        $this->put('/settings/system', [
            'system_name' => 'SiswaHub',
            'logo' => $this->fakeImage('logo.png'),
            'favicon' => $this->fakeImage('favicon.png'),
        ])->assertRedirect();

        $settings = SystemSetting::current();
        $this->assertNotNull($settings->logo_path);
        $this->assertNotNull($settings->favicon_path);
        Storage::disk('public')->assertExists($settings->logo_path);
        Storage::disk('public')->assertExists($settings->favicon_path);
    }
}