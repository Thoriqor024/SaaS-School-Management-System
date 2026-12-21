<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\SystemSetting;
use App\Models\User;
use App\Support\OptionLists;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AttendanceController extends Controller
{
    /**
     * Statuses that need a note and no times.
     */
    private const LEAVE_STATUSES = ['sick', 'leave'];

    private const SELF_STATUSES = ['present', 'late', 'sick', 'leave', 'remote', 'absent', 'holiday'];

    public function me(Request $request): Response
    {
        $user = $request->user();
        $this->ensureAttends($user);

        $today = Carbon::today();
        $settings = SystemSetting::current();

        $row = Attendance::query()
            ->where('user_id', $user->id)
            ->whereDate('work_date', $today)
            ->first();

        $month = Attendance::query()
            ->where('user_id', $user->id)
            ->whereBetween('work_date', [$today->copy()->startOfMonth()->toDateString(), $today->copy()->endOfMonth()->toDateString()]);

        $history = Attendance::query()
            ->where('user_id', $user->id)
            ->orderByDesc('work_date')
            ->limit(30)
            ->get()
            ->map(fn (Attendance $item) => $this->present($item));

        return Inertia::render('Attendance/Me', [
            'today' => [
                'date' => $today->toDateString(),
                'row' => $row ? $this->present($row) : null,
            ],
            'history' => $history,
            'workHours' => [
                'start' => $settings->work_start_time ?: '08:00',
                'end' => $settings->work_end_time ?: '16:00',
            ],
            'summary' => [
                'present' => (clone $month)->whereIn('status', ['present', 'remote'])->count(),
                'late' => (clone $month)->where('status', 'late')->count(),
                'sick' => (clone $month)->where('status', 'sick')->count(),
                'leave' => (clone $month)->where('status', 'leave')->count(),
                'incomplete' => (clone $month)->whereNotNull('check_in_at')->whereNull('check_out_at')->count(),
            ],
        ]);
    }

    public function checkIn(Request $request): RedirectResponse
    {
        $user = $request->user();
        $this->ensureAttends($user);

        $data = $request->validate([
            'mode' => ['nullable', Rule::in(['office', 'remote'])],
        ]);

        $today = Carbon::today();
        $existing = Attendance::query()
            ->where('user_id', $user->id)
            ->whereDate('work_date', $today)
            ->first();

        if ($existing) {
            return back()->with('error', $existing->check_in_at
                ? 'Anda sudah presensi masuk hari ini.'
                : 'Presensi hari ini sudah tercatat.');
        }

        $settings = SystemSetting::current();
        $startAt = Carbon::parse($today->toDateString().' '.($settings->work_start_time ?: '08:00'));
        $now = now();
        $lateMinutes = $now->greaterThan($startAt) ? (int) $startAt->diffInMinutes($now) : 0;
        $remote = ($data['mode'] ?? 'office') === 'remote';

        $status = $remote ? 'remote' : ($lateMinutes > 0 ? 'late' : 'present');

        try {
            Attendance::create([
                'user_id' => $user->id,
                'employee_id' => $user->employee_id,
                'school_id' => $user->school_id,
                'branch_id' => $user->branch_id,
                'work_date' => $today->toDateString(),
                'status' => $status,
                'check_in_at' => $now,
                'late_minutes' => $status === 'late' ? $lateMinutes : 0,
                'source' => 'self',
                'ip_address' => $request->ip(),
            ]);
        } catch (QueryException $exception) {
            if (Attendance::query()->where('user_id', $user->id)->whereDate('work_date', $today)->exists()) {
                return back()->with('error', 'Presensi hari ini sudah tercatat.');
            }

            throw $exception;
        }

        return back()->with('success', 'Presensi masuk tercatat pukul '.$now->format('H:i').'.');
    }

    public function checkOut(Request $request): RedirectResponse
    {
        $user = $request->user();
        $this->ensureAttends($user);

        $row = Attendance::query()
            ->where('user_id', $user->id)
            ->whereNotNull('check_in_at')
            ->whereNull('check_out_at')
            ->orderByDesc('check_in_at')
            ->first();

        if (! $row) {
            return back()->with('error', 'Tidak ada presensi masuk yang menunggu presensi pulang.');
        }

        if ($row->checkOutDeadline()->isPast()) {
            return back()->with('error', 'Batas 24 jam presensi pulang sudah lewat. Presensi ini tercatat belum lengkap.');
        }

        $row->update(['check_out_at' => now()]);

        return back()->with('success', 'Presensi pulang tercatat pukul '.now()->format('H:i').'.');
    }

    public function leave(Request $request): RedirectResponse
    {
        $user = $request->user();
        $this->ensureAttends($user);

        $data = $request->validate([
            'status' => ['required', Rule::in(self::LEAVE_STATUSES)],
            'notes' => ['required', 'string', 'max:500'],
        ]);

        $today = Carbon::today();

        if (Attendance::query()->where('user_id', $user->id)->whereDate('work_date', $today)->exists()) {
            return back()->with('error', 'Presensi hari ini sudah tercatat.');
        }

        try {
            Attendance::create([
                'user_id' => $user->id,
                'employee_id' => $user->employee_id,
                'school_id' => $user->school_id,
                'branch_id' => $user->branch_id,
                'work_date' => $today->toDateString(),
                'status' => $data['status'],
                'source' => 'self',
                'notes' => $data['notes'],
                'ip_address' => $request->ip(),
            ]);
        } catch (QueryException $exception) {
            if (Attendance::query()->where('user_id', $user->id)->whereDate('work_date', $today)->exists()) {
                return back()->with('error', 'Presensi hari ini sudah tercatat.');
            }

            throw $exception;
        }

        return back()->with('success', 'Presensi '.($data['status'] === 'sick' ? 'sakit' : 'izin').' tercatat.');
    }

    /**
     * The owner may fix the times of their own record within 24 hours.
     */
    public function update(Request $request, Attendance $attendance): RedirectResponse
    {
        abort_unless($attendance->user_id === $request->user()->id, 403, 'Anda hanya bisa memperbaiki presensi sendiri.');

        $deadline = $attendance->editDeadline();
        abort_if($deadline && $deadline->isPast(), 403, 'Batas 24 jam untuk memperbaiki presensi sudah lewat.');

        $data = $request->validate([
            'check_in_at' => ['required', 'date', 'before_or_equal:now'],
            'check_out_at' => ['nullable', 'date', 'after:check_in_at'],
        ]);

        $checkIn = Carbon::parse($data['check_in_at']);
        $checkOut = empty($data['check_out_at']) ? null : Carbon::parse($data['check_out_at']);

        $settings = SystemSetting::current();
        $startAt = Carbon::parse($checkIn->toDateString().' '.($settings->work_start_time ?: '08:00'));
        $lateMinutes = $checkIn->greaterThan($startAt) ? (int) $startAt->diffInMinutes($checkIn) : 0;

        $status = $attendance->status;
        if (in_array($status, ['present', 'late'], true)) {
            $status = $lateMinutes > 0 ? 'late' : 'present';
        }

        $attendance->update([
            'check_in_at' => $checkIn,
            'check_out_at' => $checkOut,
            'late_minutes' => $lateMinutes,
            'status' => $status,
        ]);

        return back()->with('success', 'Jam presensi diperbarui.');
    }

    public function index(Request $request): Response
    {
        $user = $request->user();
        $date = $request->input('date') ?: Carbon::today()->toDateString();

        $rows = Attendance::query()
            ->visibleTo($user)
            ->with(['user:id,name,job_title,email,employee_id', 'employee:id,full_name,type,position', 'branch:id,name'])
            ->whereDate('work_date', $date)
            ->when($request->input('branch_id'), fn ($q, $v) => $q->where('branch_id', $v))
            ->when($request->input('status'), fn ($q, $v) => $q->where('status', $v))
            ->orderByDesc('check_in_at')
            ->get()
            ->map(fn (Attendance $row) => [
                ...$this->present($row),
                'name' => $row->user?->name,
                'job_title' => $row->user?->job_title,
                'employee_name' => $row->employee?->full_name,
                'employee_type' => $row->employee?->type,
                'position' => $row->employee?->position,
                'branch' => $row->branch?->name,
            ]);

        $base = Attendance::query()->visibleTo($user)->whereDate('work_date', $date);

        return Inertia::render('Attendance/Index', [
            'rows' => $rows,
            'filters' => $request->only(['date', 'branch_id', 'status']),
            'date' => $date,
            'branches' => OptionLists::branches($user),
            'statuses' => self::SELF_STATUSES,
            'counts' => [
                'present' => (clone $base)->whereIn('status', ['present', 'remote'])->count(),
                'late' => (clone $base)->where('status', 'late')->count(),
                'sick' => (clone $base)->where('status', 'sick')->count(),
                'leave' => (clone $base)->where('status', 'leave')->count(),
                'incomplete' => (clone $base)->whereNotNull('check_in_at')->whereNull('check_out_at')->count(),
            ],
        ]);
    }

    private function present(Attendance $row): array
    {
        return [
            'id' => $row->id,
            'work_date' => $row->work_date?->toDateString(),
            'status' => $row->status,
            'check_in_at' => $row->check_in_at?->toIso8601String(),
            'check_out_at' => $row->check_out_at?->toIso8601String(),
            'late_minutes' => $row->late_minutes,
            'notes' => $row->notes,
            'is_complete' => $row->isComplete(),
            'can_check_out' => $row->check_in_at !== null
                && $row->check_out_at === null
                && $row->checkOutDeadline()?->isFuture(),
            'can_edit' => $row->editDeadline()?->isFuture() ?? false,
        ];
    }

    private function ensureAttends(?User $user): void
    {
        abort_unless($user, 403);
        abort_if($user->isExcludedFromAttendance(), 403, 'Akun ini tidak mengikuti presensi.');
    }
}
