<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ActivityLogController extends Controller
{
    public function index(Request $request): Response
    {
        $logs = ActivityLog::query()
            ->visibleTo($request->user())
            ->with('user:id,name,email')
            ->latest()
            ->paginate(25)
            ->withQueryString();

        return Inertia::render('Settings/ActivityLogs', [
            'logs' => $logs->through(fn (ActivityLog $log) => [
                'id' => $log->id,
                'user' => $log->user?->name ?? 'Sistem',
                'action' => $log->action,
                'method' => $log->method,
                'url' => $log->url,
                'subject_type' => $log->subject_type ? class_basename($log->subject_type) : null,
                'subject_id' => $log->subject_id,
                'properties' => $log->properties,
                'ip_address' => $log->ip_address,
                'created_at' => $log->created_at?->toDateTimeString(),
            ]),
        ]);
    }
}