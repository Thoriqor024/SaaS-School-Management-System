<?php

namespace App\Http\Controllers;

use App\Models\SystemSetting;
use App\Support\Media;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SettingsController extends Controller
{
    public function system(Request $request): Response
    {
        $settings = SystemSetting::current();

        return Inertia::render('Settings/System', [
            'settings' => [
                'system_name' => $settings->system_name,
                'academic_year' => $settings->academic_year,
                'work_start_time' => $settings->work_start_time ?: '08:00',
                'work_end_time' => $settings->work_end_time ?: '16:00',
                'employee_types' => implode(', ', $settings->employee_types ?? ['teacher', 'staff', 'general']),
                'logo_url' => Media::photoUrl($settings->logo_path),
                'favicon_url' => Media::photoUrl($settings->favicon_path),
                'seo_title' => $settings->seo_title,
                'seo_description' => $settings->seo_description,
                'seo_keywords' => $settings->seo_keywords,
            ],
        ]);
    }

    public function updateSystem(Request $request): RedirectResponse
    {
        $settings = SystemSetting::current();

        $data = $request->validate([
            'system_name' => ['required', 'string', 'max:120'],
            'academic_year' => ['nullable', 'string', 'max:32'],
            'work_start_time' => ['nullable', 'date_format:H:i'],
            'work_end_time' => ['nullable', 'date_format:H:i'],
            'employee_types' => ['nullable', 'string', 'max:500'],
            'logo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,svg,gif', 'max:2048'],
            'favicon' => ['nullable', 'file', 'mimes:ico,png,jpg,jpeg,webp,gif,svg', 'max:1024'],
            'seo_title' => ['nullable', 'string', 'max:160'],
            'seo_description' => ['nullable', 'string', 'max:500'],
            'seo_keywords' => ['nullable', 'string', 'max:500'],
        ], [
            // PHP drops a file that is over its own upload limit, so say what
            // happened instead of the generic "failed to upload" message.
            'logo.uploaded' => 'Logo gagal diunggah. Ukuran file melebihi batas server.',
            'logo.mimes' => 'Logo harus berupa JPG, PNG, WEBP, SVG, atau GIF.',
            'logo.max' => 'Ukuran logo maksimal 2 MB.',
            'favicon.uploaded' => 'Favicon gagal diunggah. Ukuran file melebihi batas server.',
            'favicon.mimes' => 'Favicon harus berupa ICO, PNG, JPG, WEBP, atau SVG.',
            'favicon.max' => 'Ukuran favicon maksimal 1 MB.',
        ]);

        if ($request->hasFile('logo')) {
            $settings->logo_path = Media::storePhoto($request->file('logo'), 'photos/system', $settings->logo_path);
        }

        if ($request->hasFile('favicon')) {
            $settings->favicon_path = Media::storePhoto($request->file('favicon'), 'photos/system', $settings->favicon_path);
        }

        $settings->system_name = $data['system_name'];
        $settings->academic_year = $data['academic_year'] ?? null;
        $settings->work_start_time = $data['work_start_time'] ?? '08:00';
        $settings->work_end_time = $data['work_end_time'] ?? '16:00';
        $settings->employee_types = ($data['employee_types'] ?? null)
            ? array_map('trim', explode(',', $data['employee_types']))
            : null;
        $settings->seo_title = $data['seo_title'] ?? null;
        $settings->seo_description = $data['seo_description'] ?? null;
        $settings->seo_keywords = $data['seo_keywords'] ?? null;
        $settings->save();

        return back()->with('success', 'Pengaturan sistem disimpan.');
    }
}
