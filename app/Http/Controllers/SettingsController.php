<?php

namespace App\Http\Controllers;

use App\Models\SystemSetting;
use App\Support\Media;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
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
                'employee_types' => implode(', ', $settings->employee_types ?? ['teacher', 'staff', 'general']),
                'logo_url' => $settings->logo_path ? Storage::disk('public')->url($settings->logo_path) : null,
                'favicon_url' => $settings->favicon_path ? Storage::disk('public')->url($settings->favicon_path) : null,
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
            'employee_types' => ['nullable', 'string', 'max:500'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,svg', 'max:2048'],
            'favicon' => ['nullable', 'file', 'mimes:ico,png,svg', 'max:512'],
            'seo_title' => ['nullable', 'string', 'max:160'],
            'seo_description' => ['nullable', 'string', 'max:500'],
            'seo_keywords' => ['nullable', 'string', 'max:500'],
        ]);

        if ($request->hasFile('logo')) {
            $settings->logo_path = Media::storePhoto($request->file('logo'), 'photos/system', $settings->logo_path);
        }

        if ($request->hasFile('favicon')) {
            if ($settings->favicon_path) {
                Media::deletePhoto($settings->favicon_path);
            }
            $settings->favicon_path = $request->file('favicon')->store('photos/system', 'public');
        }

        $settings->system_name = $data['system_name'];
        $settings->academic_year = $data['academic_year'] ?? null;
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
