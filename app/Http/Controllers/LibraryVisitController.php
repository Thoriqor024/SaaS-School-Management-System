<?php

namespace App\Http\Controllers;

use App\Models\LibraryMember;
use App\Models\LibraryVisit;
use App\Support\Csv;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Barryvdh\DomPDF\Facade\Pdf;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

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

    public function export(Request $request): HttpResponse|StreamedResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermission('library.manage'), 403);

        $validated = $request->validate([
            'format' => ['nullable', 'in:csv,pdf'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'search' => ['nullable', 'string', 'max:120'],
        ]);

        [$from, $to] = $this->periodDates($request);

        $search = trim((string) ($validated['search'] ?? ''));

        $query = LibraryVisit::query()
            ->visibleTo($user)
            ->with(['member.student:id,full_name,classroom', 'member.employee:id,full_name', 'recorder:id,name'])
            ->whereDate('visited_at', '>=', $from)
            ->whereDate('visited_at', '<=', $to)
            ->when($search !== '', fn ($q) => $q->where(function ($inner) use ($search) {
                $term = '%'.$search.'%';
                $inner->where('purpose', 'like', $term)
                    ->orWhereHas('member', fn ($m) => $m->where('member_code', 'like', $term)
                        ->orWhereHas('student', fn ($s) => $s->where('full_name', 'like', $term))
                        ->orWhereHas('employee', fn ($e) => $e->where('full_name', 'like', $term)));
            }))
            ->orderBy('visited_at');

        $visits = $query->get();

        $base = LibraryVisit::query()
            ->visibleTo($user)
            ->whereDate('visited_at', '>=', $from)
            ->whereDate('visited_at', '<=', $to);

        $counts = [
            'total' => (clone $base)->count(),
            'unique_members' => (clone $base)->distinct('library_member_id')->count('library_member_id'),
        ];

        $stamp = now()->format('Ymd-His');
        $format = $validated['format'] ?? 'csv';

        $rows = $visits->map(fn (LibraryVisit $visit) => [
            'visited_at' => $visit->visited_at?->toDateTimeString(),
            'member_code' => $visit->member?->member_code,
            'name' => $visit->member?->displayName() ?? '—',
            'member_type' => $visit->member?->member_type,
            'classroom' => $visit->member?->student?->classroom,
            'purpose' => $visit->purpose,
            'notes' => $visit->notes,
            'recorded_by' => $visit->recorder?->name,
        ])->all();

        if ($format === 'pdf') {
            return Pdf::loadView('library.visits-pdf', [
                'visits' => $rows,
                'counts' => $counts,
                'filters' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            ])
                ->setPaper('a4')
                ->download("library-visits-{$stamp}.pdf");
        }

        return response()->streamDownload(function () use ($rows, $counts, $from, $to) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");

            Csv::write($out, ['Kunjungan perpustakaan']);
            Csv::write($out, ['Period', $from->toDateString().' to '.$to->toDateString()]);
            Csv::write($out, ['Total visits', $counts['total']]);
            Csv::write($out, ['Unique members', $counts['unique_members']]);
            Csv::write($out, []);

            Csv::write($out, ['Waktu', 'Kode anggota', 'Nama', 'Tipe', 'Kelas', 'Tujuan', 'Catatan', 'Dicatat oleh']);
            foreach ($rows as $row) {
                Csv::write($out, [
                    $row['visited_at'],
                    $row['member_code'],
                    $row['name'],
                    $row['member_type'],
                    $row['classroom'] ?? '',
                    $row['purpose'],
                    $row['notes'] ?? '',
                    $row['recorded_by'] ?? '',
                ]);
            }

            fclose($out);
        }, "library-visits-{$stamp}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array{0: Carbon, 1: Carbon} */
    protected function periodDates(Request $request): array
    {
        $from = $this->parseDate($request->input('from')) ?? Carbon::today()->startOfMonth();
        $to = $this->parseDate($request->input('to')) ?? Carbon::today();

        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }

        return [$from, $to];
    }

    protected function parseDate(mixed $value): ?Carbon
    {
        if (! $value) {
            return null;
        }

        try {
            return Carbon::parse($value)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }
}