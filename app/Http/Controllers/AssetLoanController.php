<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\AssetLoan;
use App\Models\Employee;
use App\Models\Student;
use App\Support\OptionLists;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AssetLoanController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->hasPermission('assets.view'), 403);

        $search = trim((string) $request->input('search'));

        $loans = AssetLoan::query()
            ->visibleTo($user)
            ->with(['asset:id,asset_code,name,unit', 'employee:id,full_name', 'student:id,full_name', 'recorder:id,name'])
            ->when($search !== '', fn ($q) => $q->where(function ($inner) use ($search) {
                $inner->whereHas('asset', fn ($a) => $a->where('name', 'like', "%{$search}%")->orWhere('asset_code', 'like', "%{$search}%"))
                    ->orWhereHas('employee', fn ($e) => $e->where('full_name', 'like', "%{$search}%"))
                    ->orWhereHas('student', fn ($s) => $s->where('full_name', 'like', "%{$search}%"));
            }))
            ->when($request->input('status') && $request->input('status') !== 'overdue', fn ($q, $v) => $q->where('status', $v))
            ->when($request->input('status') === 'overdue', fn ($q) => $q->whereIn('status', ['borrowed', 'overdue'])->whereDate('due_at', '<', Carbon::today()))
            ->latest('borrowed_at')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (AssetLoan $loan) => [
                'id' => $loan->id,
                'asset' => $loan->asset?->name,
                'asset_code' => $loan->asset?->asset_code,
                'unit' => $loan->asset?->unit,
                'borrower' => $loan->borrowerName(),
                'borrower_type' => $loan->employee_id ? 'employee' : 'student',
                'quantity' => $loan->quantity,
                'borrowed_at' => $loan->borrowed_at?->toDateString(),
                'due_at' => $loan->due_at?->toDateString(),
                'returned_at' => $loan->returned_at?->toDateString(),
                'status' => $loan->isOverdue() ? 'overdue' : $loan->status,
                'condition_out' => $loan->condition_out,
                'condition_in' => $loan->condition_in,
                'notes' => $loan->notes,
                'recorded_by' => $loan->recorder?->name,
            ]);

        $base = AssetLoan::query()->visibleTo($user);

        $assets = Asset::query()
            ->visibleTo($user)
            ->orderBy('name')
            ->get(['id', 'asset_code', 'name', 'quantity', 'unit', 'condition', 'school_id'])
            ->map(function (Asset $asset) {
                $borrowed = (int) AssetLoan::query()
                    ->where('asset_id', $asset->id)
                    ->whereIn('status', ['borrowed', 'overdue'])
                    ->sum('quantity');

                return [
                    'id' => $asset->id,
                    'asset_code' => $asset->asset_code,
                    'name' => $asset->name,
                    'unit' => $asset->unit,
                    'quantity' => $asset->quantity,
                    'available' => max(0, $asset->quantity - $borrowed),
                    'condition' => $asset->condition,
                    'school_id' => $asset->school_id,
                ];
            })
            ->filter(fn ($asset) => $asset['available'] > 0)
            ->values();

        $employees = OptionLists::employees($user)->map(fn ($e) => ['id' => $e['id'], 'name' => $e['full_name'] ?? $e['name'] ?? '', 'school_id' => $e['school_id'] ?? null]);
        $students = OptionLists::students($user)->map(fn ($s) => ['id' => $s['id'], 'name' => $s['full_name'] ?? $s['name'] ?? '', 'school_id' => $s['school_id'] ?? null]);

        return Inertia::render('Assets/Loans', [
            'loans' => $loans,
            'assets' => $assets,
            'employees' => $employees,
            'students' => $students,
            'schools' => OptionLists::schools($user),
            'filters' => $request->only(['search', 'status']),
            'statuses' => ['borrowed', 'overdue', 'returned', 'lost'],
            'canManage' => $user->hasPermission('assets.manage'),
            'counts' => [
                'active' => (clone $base)->whereIn('status', ['borrowed', 'overdue'])->count(),
                'overdue' => (clone $base)->whereIn('status', ['borrowed', 'overdue'])->whereDate('due_at', '<', Carbon::today())->count(),
                'returned' => (clone $base)->where('status', 'returned')->count(),
                'total' => (clone $base)->count(),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermission('assets.manage'), 403);

        $data = $request->validate([
            'asset_id' => ['required', 'uuid', 'exists:assets,id'],
            'borrower_type' => ['required', Rule::in(['employee', 'student'])],
            'employee_id' => ['nullable', 'uuid', 'exists:employees,id'],
            'student_id' => ['nullable', 'uuid', 'exists:students,id'],
            'quantity' => ['required', 'integer', 'min:1'],
            'borrowed_at' => ['required', 'date'],
            'due_at' => ['nullable', 'date', 'after_or_equal:borrowed_at'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $asset = Asset::findOrFail($data['asset_id']);
        $this->ensureRecordScope($request, $asset->school_id);

        if ($data['borrower_type'] === 'employee') {
            $borrowerId = $data['employee_id'] ?? null;
            if (! $borrowerId) {
                throw ValidationException::withMessages(['employee_id' => 'Pilih karyawan yang meminjam.']);
            }
            if (Employee::whereKey($borrowerId)->value('school_id') !== $asset->school_id) {
                throw ValidationException::withMessages(['employee_id' => 'Karyawan ini berasal dari sekolah yang berbeda.']);
            }
        } else {
            $borrowerId = $data['student_id'] ?? null;
            if (! $borrowerId) {
                throw ValidationException::withMessages(['student_id' => 'Pilih siswa yang meminjam.']);
            }
            if (Student::whereKey($borrowerId)->value('school_id') !== $asset->school_id) {
                throw ValidationException::withMessages(['student_id' => 'Siswa ini berasal dari sekolah yang berbeda.']);
            }
        }

        // Lock the asset row so two requests cannot borrow the same units.
        $error = DB::transaction(function () use ($asset, $data, $borrowerId, $user) {
            $locked = Asset::query()->whereKey($asset->id)->lockForUpdate()->firstOrFail();

            $borrowedQty = (int) AssetLoan::query()
                ->where('asset_id', $locked->id)
                ->whereIn('status', ['borrowed', 'overdue'])
                ->sum('quantity');

            if ($data['quantity'] > $locked->quantity - $borrowedQty) {
                return 'Jumlah melebihi stok tersedia ('.max(0, $locked->quantity - $borrowedQty).').';
            }

            AssetLoan::create([
                'school_id' => $locked->school_id,
                'asset_id' => $locked->id,
                'employee_id' => $data['borrower_type'] === 'employee' ? $borrowerId : null,
                'student_id' => $data['borrower_type'] === 'student' ? $borrowerId : null,
                'quantity' => $data['quantity'],
                'borrowed_at' => $data['borrowed_at'],
                'due_at' => $data['due_at'] ?? null,
                'status' => 'borrowed',
                'notes' => $data['notes'] ?? null,
                'recorded_by' => $user->id,
            ]);

            return null;
        });

        if ($error !== null) {
            throw ValidationException::withMessages(['quantity' => $error]);
        }

        return back()->with('success', 'Aset berhasil dipinjamkan.');
    }

    public function returnLoan(Request $request, AssetLoan $loan): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermission('assets.manage'), 403);
        abort_unless($this->canAccess($request, $loan->school_id), 403);

        $data = $request->validate([
            'condition' => ['nullable', Rule::in(['good', 'minor_damage', 'major_damage', 'broken'])],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $affected = AssetLoan::query()
            ->whereKey($loan->id)
            ->whereIn('status', ['borrowed', 'overdue'])
            ->update([
                'returned_at' => Carbon::today(),
                'status' => 'returned',
                'condition_in' => $data['condition'] ?? $loan->condition_out,
                'notes' => $data['notes'] ?? $loan->notes,
                'updated_at' => now(),
            ]);

        return back()->with('success', $affected === 1 ? 'Aset dikembalikan.' : 'Pinjaman ini sudah ditutup.');
    }

    public function destroy(Request $request, AssetLoan $loan): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermission('assets.manage'), 403);
        abort_unless($this->canAccess($request, $loan->school_id), 403);

        $loan->delete();

        return back()->with('success', 'Catatan pinjaman dihapus.');
    }
}