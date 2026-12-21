<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\User;
use App\Support\Csv;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ActivityLogController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        $logs = $this->filtered($request)
            ->with('user:id,name,email')
            ->latest()
            ->paginate(25)
            ->withQueryString()
            ->through(fn (ActivityLog $log) => [
                'id' => $log->id,
                'user' => $log->user?->name ?? 'Sistem',
                'user_email' => $log->user?->email,
                'action' => $log->action,
                'method' => $log->method,
                'url' => $log->url,
                'subject_type' => $log->subject_type ? class_basename($log->subject_type) : null,
                'subject_id' => $log->subject_id,
                'properties' => $log->properties,
                'ip_address' => $log->ip_address,
                'created_at' => $log->created_at?->toDateTimeString(),
            ]);

        return Inertia::render('Settings/ActivityLogs', [
            'logs' => $logs,
            'filters' => $request->only(['search', 'user_id', 'method', 'from', 'to']),
            'users' => User::query()
                ->when(! $user->hasGroupScope(), fn ($q) => $q->where('school_id', $user->school_id))
                ->orderBy('name')
                ->get(['id', 'name']),
            'methods' => ['POST', 'PUT', 'PATCH', 'DELETE'],
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $logs = $this->filtered($request)->with('user:id,name,email')->latest()->get();
        $stamp = now()->format('Ymd-His');

        return response()->streamDownload(function () use ($logs) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel opens it correctly.

            Csv::write($out, ['Waktu', 'Pengguna', 'Email', 'Aksi', 'Metode', 'URL', 'Objek', 'ID objek', 'IP', 'Properti']);
            foreach ($logs as $log) {
                Csv::write($out, [
                    $log->created_at?->toDateTimeString(),
                    $log->user?->name ?? 'Sistem',
                    $log->user?->email,
                    $log->action,
                    $log->method,
                    $log->url,
                    $log->subject_type ? class_basename($log->subject_type) : null,
                    $log->subject_id,
                    $log->ip_address,
                    $log->properties ? json_encode($log->properties, JSON_UNESCAPED_UNICODE) : null,
                ]);
            }

            fclose($out);
        }, "activity-logs-{$stamp}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    protected function filtered(Request $request): Builder
    {
        $search = trim((string) $request->input('search'));

        return ActivityLog::query()
            ->visibleTo($request->user())
            ->when($search !== '', fn ($q) => $q->where(function ($inner) use ($search) {
                $inner->where('action', 'like', "%{$search}%")
                    ->orWhere('url', 'like', "%{$search}%")
                    ->orWhere('ip_address', 'like', "%{$search}%")
                    ->orWhereHas('user', fn ($u) => $u
                        ->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%"));
            }))
            ->when($request->input('user_id'), fn ($q, $v) => $q->where('user_id', $v))
            ->when($request->input('method'), fn ($q, $v) => $q->where('method', strtoupper((string) $v)))
            ->when($request->input('from'), fn ($q, $v) => $q->whereDate('created_at', '>=', $v))
            ->when($request->input('to'), fn ($q, $v) => $q->whereDate('created_at', '<=', $v));
    }
}
