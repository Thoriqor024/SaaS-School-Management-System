<?php

namespace App\Http\Middleware;

use App\Models\SystemSetting;
use App\Support\Media;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     */
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Props shared with every Inertia response.
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $settings = SystemSetting::current();

        return [
            ...parent::share($request),
            'appName' => $settings->system_name ?: config('app.name'),
            // Teachers and system admins do not clock in. Students have no account.
            'attendanceRequired' => $user ? ! $user->isExcludedFromAttendance() : false,
            'systemSettings' => [
                'system_name' => $settings->system_name,
                'academic_year' => $settings->academic_year,
                'logo_url' => Media::photoUrl($settings->logo_path),
                'favicon_url' => Media::photoUrl($settings->favicon_path),
                'seo_title' => $settings->seo_title,
                'seo_description' => $settings->seo_description,
                'seo_keywords' => $settings->seo_keywords,
                'updated_at' => $settings->updated_at?->toIso8601String(),
            ],
            // Token terbaru ikut setiap respons Inertia. Tag <meta> di dokumen
            // tidak ikut berubah saat Inertia berpindah halaman, jadi token di
            // sana bisa kedaluwarsa setelah sesi diperbarui (mis. sesudah login).
            'csrfToken' => $request->session()->token(),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'job_title' => $user->job_title,
                    'avatar_color' => $user->avatar_color,
                    'initials' => $user->initials(),
                    'photo_url' => Media::photoUrl($user->employee?->photo_path),
                    'school' => $user->school?->only('id', 'name'),
                    'branch' => $user->branch?->only('id', 'name'),
                    'is_super_admin' => $user->isSuperAdmin(),
                    'roles' => $user->roles->map(fn ($role) => [
                        'id' => $role->id,
                        'name' => $role->name,
                        'slug' => $role->slug,
                    ])->values(),
                    'permissions' => $user->permissionSlugs(),
                ] : null,
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
            'notifications' => fn () => $user ? [
                'unread' => $user->unreadNotifications()->count(),
                'items' => $user->notifications()->latest()->limit(10)->get()->map(fn ($notification) => [
                    'id' => $notification->id,
                    'title' => $notification->data['title'] ?? 'Notifikasi',
                    'body' => $notification->data['body'] ?? null,
                    'url' => $notification->data['url'] ?? null,
                    'read' => $notification->read_at !== null,
                    'created_at' => $notification->created_at?->toIso8601String(),
                ])->values(),
            ] : null,
        ];
    }
}
