<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\School;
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

    public function test_settings_form_accepts_files_through_post(): void
    {
        $this->actingAs($this->admin());

        // The browser page sends an Inertia POST because PHP cannot read files
        // from a multipart PUT body.
        $this->post('/settings/system', [
            'system_name' => 'SiswaHub Baru',
            'academic_year' => '2027/2028',
            'logo' => $this->fakeImage('logo.png'),
            'favicon' => $this->fakeImage('favicon.png'),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $settings = SystemSetting::current()->fresh();
        $this->assertSame('SiswaHub Baru', $settings->system_name);
        $this->assertNotNull($settings->logo_path);
        $this->assertNotNull($settings->favicon_path);
        Storage::disk('public')->assertExists($settings->logo_path);
    }

    public function test_logo_and_jpeg_favicon_are_saved_together(): void
    {
        $this->actingAs($this->admin());

        // The same artwork is often used for both fields. A JPEG favicon used to
        // fail validation and block the logo as well.
        $this->post('/settings/system', [
            'system_name' => 'SiswaHub Logo',
            'logo' => UploadedFile::fake()->create('logo.jpg', 40, 'image/jpeg'),
            'favicon' => UploadedFile::fake()->create('favicon.jpg', 10, 'image/jpeg'),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $settings = SystemSetting::current()->fresh();
        $this->assertNotNull($settings->logo_path);
        $this->assertNotNull($settings->favicon_path);
        Storage::disk('public')->assertExists($settings->logo_path);
        Storage::disk('public')->assertExists($settings->favicon_path);
    }

    public function test_saved_settings_are_shared_with_every_page(): void
    {
        $this->actingAs($this->admin());

        $this->post('/settings/system', [
            'system_name' => 'SiswaHub Baru',
            'academic_year' => '2027/2028',
            'logo' => $this->fakeImage('logo.png'),
            'favicon' => $this->fakeImage('favicon.png'),
        ])->assertRedirect();

        $page = $this->get('/settings/system')->assertOk()->viewData('page');

        $this->assertSame('SiswaHub Baru', $page['props']['appName']);
        $this->assertSame('2027/2028', $page['props']['systemSettings']['academic_year']);
        $this->assertStringStartsWith('/media/photos/system/', $page['props']['systemSettings']['logo_url']);
        $this->assertStringStartsWith('/media/photos/system/', $page['props']['systemSettings']['favicon_url']);
    }

    public function test_employee_page_counts_and_filters_use_employee_types_from_settings(): void
    {
        $this->actingAs($this->admin());

        $settings = SystemSetting::current();
        $settings->employee_types = ['teacher', 'staff', 'general', 'security'];
        $settings->save();

        $school = School::orderBy('code')->firstOrFail();

        $this->post('/employees', [
            'school_id' => $school->id,
            'employee_number' => 'EMP-SEC-1',
            'full_name' => 'Security Guard',
            'gender' => 'male',
            'type' => 'security',
            'employment_status' => 'permanent',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $props = $this->get('/employees')->assertOk()->viewData('page')['props'];

        $this->assertContains('security', $props['types']);
        $this->assertSame(1, $props['counts']['by_type']['security']);
        $this->assertSame(Employee::count(), $props['counts']['total']);

        $filtered = $this->get('/employees?type=security')->assertOk()->viewData('page')['props'];
        $this->assertSame(['Security Guard'], collect($filtered['employees']['data'])->pluck('full_name')->all());

        $dashboard = collect($this->get('/')->assertOk()->viewData('page')['props']['employeesByType'])->keyBy('type');
        $this->assertSame('Security', $dashboard['security']['label']);
        $this->assertSame(1, $dashboard['security']['value']);
    }

    public function test_reports_and_exports_use_employee_types_from_settings(): void
    {
        $this->actingAs($this->admin());

        $settings = SystemSetting::current();
        $settings->employee_types = ['teacher', 'staff', 'general', 'security'];
        $settings->save();

        $report = collect($this->get('/reports')->assertOk()->viewData('page')['props']['employeesByType'])->keyBy('type');

        $this->assertSame('Security', $report['security']['label']);
        $this->assertSame(0, $report['security']['value']);
        $this->assertTrue($report->has('teacher'));

        $csv = $this->get('/reports/export?format=csv')->assertOk()->streamedContent();
        $this->assertStringContainsString('Security', $csv);
        $this->get('/reports/export?format=pdf')->assertOk();
    }
}