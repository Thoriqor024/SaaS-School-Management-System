<?php

namespace App\Http\Controllers;

use App\Models\LibraryMember;
use App\Models\LibraryVisit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class LibraryVisitController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->hasPermission('library.view'), 403);

        $filters = [
            'search' => trim((string) $request->query('search', '')),
            'from' => trim((string) $request->query('from', '')),
            'to' => trim((string) $request->query('to', '')),
        ];

        $applyDate = function ($query) use ($filters) {
            if ($filters['from'] !== '') {
                $query->whereDate('visited_at', '>=', $filters['from']);
            }
            if ($filters['to'] !== '') {
                $query->whereDate('visited_at', '<=', $filters['to']);
            }

            return $query;
        };

        $base = $applyDate(LibraryVisit::query()->visibleTo($user));

        $visits = $applyDate(LibraryVisit::query()
            ->visibleTo($user)
            ->with(['member.student:id,full_name,classroom', 'member.employee:id,full_name', 'recorder:id,name'])
            ->latest('visited_at'))
            ->when($filters['search'] !== '', fn ($q) => $q->where(function ($inner) use ($filters) {
                $term = '%'.$filters['search'].'%';
                $inner->where('purpose', 'like', $term)
                    ->orWhereHas('member', fn ($m) => $m->where('member_code', 'like', $term)
                        ->orWhereHas('student', fn ($s) => $s->where('full_name', 'like', $term))
                        ->orWhereHas('employee', fn ($e) => $e->where('full_name', 'like', $term)));
            }))
            ->paginate(15)
            ->withQueryString()
            ->through(fn (LibraryVisit $visit) => [
                'id' => $visit->id,
                'member_code' => $visit->member?->member_code,
                'name' => $visit->member?->displayName() ?? '—',
                'member_type' => $visit->member?->member_type,
                'classroom' => $visit->member?->student?->classroom,
                'purpose' => $visit->purpose,
                'notes' => $visit->notes,
                'visited_at' => $visit->visited_at?->toDateTimeString(),
                'recorded_by' => $visit->recorder?->name,
            ]);

        $today = Carbon::today();

        return Inertia::render('Library/Visits', [
            'visits' => $visits,
            'filters' => $filters,
            'canManage' => $user->hasPermission('library.manage'),
            'purposes' => ['Baca di tempat', 'Pinjam buku', 'Kembalikan buku', 'Penelitian', 'Lainnya'],
            'counts' => [
                'total' => (clone $base)->count(),
                'today' => (clone $base)->whereDate('visited_at', $today)->count(),
                'this_month' => (clone $base)->whereMonth('visited_at', $today->month)->whereYear('visited_at', $today->year)->count(),
                'unique_members' => (clone $base)->whereMonth('visited_at', $today->month)->whereYear('visited_at', $today->year)->distinct('library_member_id')->count('library_member_id'),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermission('library.view'), 403);

        $data = $request->validate([
            'member_code' => ['required', 'string', 'max:64'],
            'purpose' => ['required', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $member = LibraryMember::query()
            ->where('member_code', trim($data['member_code']))
            ->first();

        if (! $member) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'member_code' => 'Kode anggota tidak ditemukan.',
            ]);
        }

        $this->ensureRecordScope($request, $member->school_id);

        if ($member->status !== 'active') {
            return back()->with('error', 'Keanggotaan ini tidak aktif.');
        }

        LibraryVisit::create([
            'school_id' => $member->school_id,
            'library_member_id' => $member->id,
            'visited_at' => Carbon::now(),
            'purpose' => $data['purpose'],
            'notes' => $data['notes'] ?? null,
            'recorded_by' => $user->id,
        ]);

        return back()->with('success', $member->displayName().' tercatat berkunjung.');
    }

    public function destroy(Request $request, LibraryVisit $visit): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermission('library.manage'), 403);
        abort_unless($this->canAccess($request, $visit->school_id), 403);

        $visit->delete();

        return back()->with('success', 'Catatan kunjungan dihapus.');
    }
}