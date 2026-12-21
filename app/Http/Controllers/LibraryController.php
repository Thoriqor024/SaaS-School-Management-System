<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Models\BookLoan;
use App\Models\Employee;
use App\Models\LibraryMember;
use App\Models\LibraryPolicy;
use App\Models\LoanRenewalKey;
use App\Models\Student;
use App\Support\Media;
use App\Support\OptionLists;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class LibraryController extends Controller
{
    public function members(Request $request): Response
    {
        $user = $request->user();
        $search = trim((string) $request->input('search'));

        $members = LibraryMember::query()
            ->visibleTo($user)
            ->with(['student:id,full_name,nisn,classroom,photo_path', 'employee:id,full_name,position,photo_path', 'branch:id,name'])
            ->withCount(['activeLoans'])
            ->when($search !== '', fn ($q) => $q->where(function ($inner) use ($search) {
                $inner->where('member_code', 'like', "%{$search}%")
                    ->orWhereHas('student', fn ($s) => $s->where('full_name', 'like', "%{$search}%"))
                    ->orWhereHas('employee', fn ($e) => $e->where('full_name', 'like', "%{$search}%"));
            }))
            ->when($request->input('member_type'), fn ($q, $v) => $q->where('member_type', $v))
            ->when($request->input('status'), fn ($q, $v) => $q->where('status', $v))
            ->latest('created_at')
            ->paginate(10)
            ->withQueryString()
            ->through(fn (LibraryMember $member) => [
                'id' => $member->id,
                'member_code' => $member->member_code,
                'member_type' => $member->member_type,
                'name' => $member->displayName(),
                'identity' => $member->student?->nisn ?? $member->employee?->position,
                'classroom' => $member->student?->classroom,
                'branch' => $member->branch?->name,
                'joined_at' => $member->joined_at?->toDateString(),
                'expires_at' => $member->expires_at?->toDateString(),
                'max_loans' => $member->max_loans,
                'status' => $member->status,
                'active_loans' => $member->active_loans_count,
                'photo_url' => Media::photoUrl($member->student?->photo_path ?? $member->employee?->photo_path),
            ]);

        $base = LibraryMember::query()->visibleTo($user);

        return Inertia::render('Library/Members', [
            'members' => $members,
            'students' => OptionLists::students($user),
            'employees' => OptionLists::employees($user),
            'schools' => OptionLists::schools($user),
            'branches' => OptionLists::branches($user),
            'filters' => $request->only(['search', 'member_type', 'status']),
            'counts' => [
                'total' => (clone $base)->count(),
                'students' => (clone $base)->where('member_type', 'student')->count(),
                'employees' => (clone $base)->where('member_type', 'employee')->count(),
                'active' => (clone $base)->where('status', 'active')->count(),
            ],
        ]);
    }

    public function storeMember(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'school_id' => ['required', 'uuid', 'exists:schools,id'],
            'branch_id' => ['nullable', 'uuid', 'exists:branches,id'],
            'member_type' => ['required', Rule::in(['student', 'employee'])],
            'student_id' => ['nullable', 'uuid', 'exists:students,id'],
            'employee_id' => ['nullable', 'uuid', 'exists:employees,id'],
            'joined_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date', 'after:joined_at'],
            'max_loans' => ['required', 'integer', 'min:1', 'max:20'],
            'status' => ['required', Rule::in(['active', 'suspended', 'expired'])],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $this->ensureRecordScope($request, $data['school_id'], $data['branch_id'] ?? null);

        $personId = $data['member_type'] === 'student' ? ($data['student_id'] ?? null) : ($data['employee_id'] ?? null);

        if (! $personId) {
            return back()->with('error', 'Pilih orang yang akan didaftarkan sebagai anggota.');
        }

        $personSchoolId = $data['member_type'] === 'student'
            ? Student::whereKey($personId)->value('school_id')
            : Employee::whereKey($personId)->value('school_id');

        if ($personSchoolId !== $data['school_id']) {
            $person = $data['member_type'] === 'student' ? 'student' : 'employee';

            throw ValidationException::withMessages([
                $person.'_id' => 'This '.$person.' belongs to another school. Select a '.$person.' from the school chosen above.',
            ]);
        }

        if (LibraryMember::where('member_type', $data['member_type'])
            ->when($data['member_type'] === 'student', fn ($q) => $q->where('student_id', $personId))
            ->when($data['member_type'] === 'employee', fn ($q) => $q->where('employee_id', $personId))
            ->exists()) {
            return back()->with('error', 'Orang ini sudah terdaftar sebagai anggota perpustakaan.');
        }

        LibraryMember::create([
            ...$data,
            'member_code' => 'LIB-'.strtoupper(Str::random(6)),
            'joined_at' => $data['joined_at'] ?? now()->toDateString(),
        ]);

        return back()->with('success', 'Keanggotaan perpustakaan didaftarkan.');
    }

    public function updateMember(Request $request, LibraryMember $member): RedirectResponse
    {
        $data = $request->validate([
            'expires_at' => ['nullable', 'date'],
            'max_loans' => ['required', 'integer', 'min:1', 'max:20'],
            'status' => ['required', Rule::in(['active', 'suspended', 'expired'])],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $this->ensureRecordScope($request, $member->school_id);

        $member->update($data);

        return back()->with('success', 'Keanggotaan diperbarui.');
    }

    public function destroyMember(Request $request, LibraryMember $member): RedirectResponse
    {
        abort_unless($this->canAccess($request, $member->school_id), 403);

        if ($member->activeLoans()->exists()) {
            return back()->with('error', 'Anggota ini masih meminjam buku.');
        }

        $member->delete();

        return back()->with('success', 'Keanggotaan dihapus.');
    }

    public function memberShow(Request $request, LibraryMember $member): Response
    {
        abort_unless($this->canAccess($request, $member->school_id), 403);

        $member->load(['student:id,full_name,nisn,classroom,photo_path', 'employee:id,full_name,position,photo_path', 'branch:id,name']);

        $active = BookLoan::query()
            ->where('library_member_id', $member->id)
            ->whereIn('status', ['borrowed', 'overdue'])
            ->with(['book:id,title,barcode', 'recorder:id,name'])
            ->orderBy('due_at')
            ->get();

        $history = BookLoan::query()
            ->where('library_member_id', $member->id)
            ->with(['book:id,title,barcode', 'recorder:id,name'])
            ->latest('borrowed_at')
            ->limit(50)
            ->get();

        $outstandingFine = (float) BookLoan::query()
            ->where('library_member_id', $member->id)
            ->where('fine_amount', '>', 0)
            ->whereNull('fine_paid_at')
            ->sum('fine_amount');

        return Inertia::render('Library/MemberDetail', [
            'member' => [
                'id' => $member->id,
                'name' => $member->displayName(),
                'member_code' => $member->member_code,
                'member_type' => $member->member_type,
                'identity' => $member->student?->nisn ?? $member->employee?->position,
                'classroom' => $member->student?->classroom,
                'branch' => $member->branch?->name,
                'status' => $member->status,
                'joined_at' => $member->joined_at?->toDateString(),
                'expires_at' => $member->expires_at?->toDateString(),
                'max_loans' => $member->max_loans,
                'notes' => $member->notes,
                'photo_url' => Media::photoUrl($member->student?->photo_path ?? $member->employee?->photo_path),
            ],
            'active_loans' => $this->memberLoanRows($active),
            'history' => $this->memberLoanRows($history),
            'outstanding_fine' => $outstandingFine,
            'can_manage' => $request->user()->hasPermission('library.manage'),
        ]);
    }

    public function loans(Request $request): Response
    {
        $user = $request->user();
        $search = trim((string) $request->input('search'));

        $policyCache = [];

        $loans = BookLoan::query()
            ->visibleTo($user)
            ->with([
                'book:id,title,barcode,author',
                'member:id,member_code,member_type,student_id,employee_id',
                'member.student:id,full_name,classroom',
                'member.employee:id,full_name',
                'recorder:id,name',
            ])
            ->when($search !== '', fn ($q) => $q->where(function ($inner) use ($search) {
                $inner->whereHas('book', fn ($b) => $b->where('title', 'like', "%{$search}%"))
                    ->orWhereHas('member', fn ($m) => $m->where('member_code', 'like', "%{$search}%")
                        ->orWhereHas('student', fn ($s) => $s->where('full_name', 'like', "%{$search}%"))
                        ->orWhereHas('employee', fn ($e) => $e->where('full_name', 'like', "%{$search}%")));
            }))
            ->when($request->input('status') === 'overdue', fn ($q) => $q
                ->whereIn('status', ['borrowed', 'overdue'])
                ->whereDate('due_at', '<', Carbon::today()))
            ->when($request->input('status') && $request->input('status') !== 'overdue', fn ($q, $v) => $q->where('status', $v))
            ->when($request->input('overdue'), fn ($q) => $q->whereIn('status', ['borrowed', 'overdue'])->whereDate('due_at', '<', Carbon::today()))
            ->latest('borrowed_at')
            ->paginate(10)
            ->withQueryString()
            ->through(function (BookLoan $loan) use (&$policyCache) {
                $policy = $policyCache[$loan->school_id] ??= LibraryPolicy::forSchool($loan->school_id);

                return [
                    'id' => $loan->id,
                    'book' => $loan->book?->title,
                    'barcode' => $loan->book?->barcode,
                    'member' => $loan->member?->displayName(),
                    'member_code' => $loan->member?->member_code,
                    'member_type' => $loan->member?->member_type,
                    'classroom' => $loan->member?->student?->classroom,
                    'borrowed_at' => $loan->borrowed_at?->toDateString(),
                    'due_at' => $loan->due_at?->toDateString(),
                    'returned_at' => $loan->returned_at?->toDateString(),
                    'status' => $loan->isOverdue() ? 'overdue' : $loan->status,
                    'recorded_by' => $loan->recorder?->name,
                    'notes' => $loan->notes,
                    'condition' => $loan->condition_on_return,
                    'fine' => (float) $loan->fine_amount,
                    'fine_paid' => $loan->fine_paid_at !== null,
                    'days_late' => $policy->rawLateDays($loan->due_at),
                    'renewals' => $loan->renewals,
                    'renewable' => in_array($loan->status, ['borrowed', 'overdue'], true)
                        && $loan->renewals < $policy->max_renewals,
                ];
            });

        $base = BookLoan::query()->visibleTo($user);

        return Inertia::render('Library/Loans', [
            'loans' => $loans,
            'books' => Book::query()->visibleTo($user)->where('available_copies', '>', 0)->orderBy('title')->get(['id', 'title', 'barcode', 'available_copies']),
            'members' => LibraryMember::query()->visibleTo($user)->with(['student:id,full_name', 'employee:id,full_name'])->where('status', 'active')->get()
                ->map(fn (LibraryMember $member) => [
                    'id' => $member->id,
                    'label' => $member->displayName().' ('.$member->member_code.')',
                    'max_loans' => $member->max_loans,
                    'active_loans' => $member->activeLoans()->count(),
                ]),
            'filters' => $request->only(['search', 'status', 'overdue']),
            'statuses' => ['borrowed', 'returned', 'lost'],
            'default_due_date' => Carbon::today()
                ->addDays(LibraryPolicy::forSchool($user->school_id)->loan_days)
                ->toDateString(),
            'counts' => [
                'active' => (clone $base)->whereIn('status', ['borrowed', 'overdue'])->count(),
                'overdue' => (clone $base)->whereIn('status', ['borrowed', 'overdue'])->whereDate('due_at', '<', Carbon::today())->count(),
                'returned_this_month' => (clone $base)->whereNotNull('returned_at')->whereMonth('returned_at', Carbon::today()->month)->count(),
                'total' => (clone $base)->count(),
                'fines_outstanding' => (float) (clone $base)->where('fine_amount', '>', 0)->whereNull('fine_paid_at')->sum('fine_amount'),
            ],
        ]);
    }

    public function storeLoan(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'book_id' => ['required', 'uuid', 'exists:books,id'],
            'library_member_id' => ['required', 'uuid', 'exists:library_members,id'],
            'borrowed_at' => ['required', 'date'],
            'due_at' => ['nullable', 'date', 'after_or_equal:borrowed_at'],
            'notes' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['nullable', 'string', 'max:64'],
        ]);

        $book = Book::findOrFail($data['book_id']);
        $member = LibraryMember::findOrFail($data['library_member_id']);

        $this->ensureRecordScope($request, $book->school_id);

        if ($member->school_id !== $book->school_id) {
            return back()->with('error', 'Keanggotaan ini berasal dari sekolah yang berbeda dengan buku.');
        }

        if ($member->status !== 'active') {
            return back()->with('error', 'Keanggotaan ini tidak aktif.');
        }

        if ($member->expires_at && $member->expires_at->isPast()) {
            return back()->with('error', 'Keanggotaan ini berakhir pada '.$member->expires_at->toDateString().'. Perpanjang sebelum meminjamkan.');
        }

        $policy = LibraryPolicy::forSchool($book->school_id);
        $borrowedAt = Carbon::parse($data['borrowed_at']);
        $dueAt = isset($data['due_at'])
            ? Carbon::parse($data['due_at'])
            : $borrowedAt->copy()->addDays($policy->loan_days);

        $key = $data['idempotency_key'] ?? null;

        // The idempotency key identifies one submit attempt, not one book/member
        // pair: a retry is a no-op, while a new key is a deliberate extra copy
        // (a teacher may borrow several copies of the same title).
        if ($key && ($existing = BookLoan::query()->where('idempotency_key', $key)->first())) {
            return $this->duplicateIssueResponse($existing, $book, $member);
        }

        try {
            $result = DB::transaction(function () use ($book, $member, $data, $request, $key, $borrowedAt, $dueAt) {
                $lockedBook = Book::query()->whereKey($book->id)->lockForUpdate()->firstOrFail();

                if ($key) {
                    $duplicate = BookLoan::query()
                        ->where('idempotency_key', $key)
                        ->lockForUpdate()
                        ->first();

                    if ($duplicate) {
                        return ['outcome' => $duplicate->book_id === $lockedBook->id
                            && $duplicate->library_member_id === $member->id ? 'already' : 'key-conflict'];
                    }
                }

                if ($lockedBook->available_copies < 1) {
                    return ['outcome' => 'unavailable'];
                }

                // Lock the member row too: a count() lock alone cannot stop two
                // first loans from both passing the max_loans check.
                $lockedMember = LibraryMember::query()->whereKey($member->id)->lockForUpdate()->firstOrFail();

                $activeLoans = BookLoan::query()
                    ->where('library_member_id', $member->id)
                    ->whereIn('status', ['borrowed', 'overdue'])
                    ->lockForUpdate()
                    ->count();

                if ($activeLoans >= $lockedMember->max_loans) {
                    return ['outcome' => 'limit'];
                }

                $lockedBook->decrement('available_copies');

                BookLoan::create([
                    'school_id' => $lockedBook->school_id,
                    'book_id' => $lockedBook->id,
                    'library_member_id' => $member->id,
                    'borrowed_at' => $borrowedAt->toDateString(),
                    'due_at' => $dueAt->toDateString(),
                    'notes' => $data['notes'] ?? null,
                    'status' => 'borrowed',
                    'recorded_by' => $request->user()->id,
                    'idempotency_key' => $key,
                ]);

                return ['outcome' => 'issued'];
            });
        } catch (QueryException $exception) {
            // Two concurrent submits with the same key raced past the check above;
            // the unique index rolled one of them back.
            if ($key && ($duplicate = BookLoan::query()->where('idempotency_key', $key)->first())) {
                return $this->duplicateIssueResponse($duplicate, $book, $member);
            }

            throw $exception;
        }

        return match ($result['outcome']) {
            'already' => back()->with('success', 'Pinjaman ini sudah tercatat sebelumnya, tidak ada yang berubah.'),
            'key-conflict' => back()->with('error', 'Kunci idempotensi ini sudah dipakai untuk buku atau anggota lain.'),
            'unavailable' => back()->with('error', 'Tidak ada salinan buku ini yang tersedia sekarang.'),
            'limit' => back()->with('error', 'Anggota ini sudah mencapai batas pinjaman bersamaan.'),
            default => back()->with('success', 'Buku dipinjamkan kepada '.$member->displayName().'.'),
        };
    }

    protected function duplicateIssueResponse(BookLoan $existing, Book $book, LibraryMember $member): RedirectResponse
    {
        if ($existing->book_id !== $book->id || $existing->library_member_id !== $member->id) {
            return back()->with('error', 'Kunci idempotensi ini sudah dipakai untuk buku atau anggota lain.');
        }

        return back()->with('success', 'Pinjaman ini sudah tercatat sebelumnya, tidak ada yang berubah.');
    }

    public function returnLoan(Request $request, BookLoan $loan): RedirectResponse
    {
        abort_unless($this->canAccess($request, $loan->school_id), 403);

        $data = $request->validate([
            'condition' => ['nullable', Rule::in(['good', 'damaged'])],
        ]);

        $condition = $data['condition'] ?? 'good';
        $fine = LibraryPolicy::forSchool($loan->school_id)->fineFor($loan->due_at);

        // A conditional update makes returning idempotent: only the request that
        // actually flips the status increases available_copies, so a double click
        // or a retried request leaves the stock untouched the second time.
        $returned = DB::transaction(function () use ($loan, $condition, $fine) {
            $affected = BookLoan::query()
                ->whereKey($loan->id)
                ->whereIn('status', ['borrowed', 'overdue'])
                ->update([
                    'returned_at' => Carbon::today(),
                    'status' => 'returned',
                    'condition_on_return' => $condition,
                    'fine_amount' => $fine,
                    'updated_at' => now(),
                ]);

            if ($affected === 1) {
                Book::query()->whereKey($loan->book_id)->increment('available_copies');
            }

            return $affected === 1;
        });

        $message = $fine > 0
            ? 'Buku ditandai dikembalikan dengan denda '.number_format($fine, 0, ',', '.').'.'
            : 'Buku ditandai dikembalikan.';

        return back()->with(
            'success',
            $returned ? $message : 'Pinjaman ini sudah ditutup — tidak ada yang berubah.'
        );
    }

    /**
     * Mark a loan as lost. The copy never returns to stock and the replacement
     * cost becomes an outstanding fine. Only the first call changes anything.
     */
    public function markLost(Request $request, BookLoan $loan): RedirectResponse
    {
        abort_unless($this->canAccess($request, $loan->school_id), 403);

        $data = $request->validate([
            'replacement_cost' => ['required', 'numeric', 'min:0', 'max:100000000'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $affected = BookLoan::query()
            ->whereKey($loan->id)
            ->whereIn('status', ['borrowed', 'overdue'])
            ->update([
                'status' => 'lost',
                'condition_on_return' => 'lost',
                'fine_amount' => $data['replacement_cost'],
                'fine_paid_at' => null,
                'notes' => $data['notes'] ?? $loan->notes,
                'updated_at' => now(),
            ]);

        return back()->with(
            'success',
            $affected === 1
                ? 'Pinjaman ditandai hilang dan biaya penggantian dicatat.'
                : 'Pinjaman ini sudah selesai — tidak ada yang berubah.'
        );
    }

    /**
     * Extend a loan by the policy renewal window. Every used key is recorded per
     * loan, so replaying any earlier key never extends the loan again; a key
     * belonging to another loan is rejected instead of being reported as success.
     */
    public function renewLoan(Request $request, BookLoan $loan): RedirectResponse
    {
        abort_unless($this->canAccess($request, $loan->school_id), 403);

        $data = $request->validate([
            'idempotency_key' => ['nullable', 'string', 'max:64'],
        ]);

        $key = $data['idempotency_key'] ?? null;
        $policy = LibraryPolicy::forSchool($loan->school_id);

        if ($key && ($used = LoanRenewalKey::query()->where('idempotency_key', $key)->first())) {
            return $this->renewalKeyResponse($used, $loan);
        }

        try {
            $outcome = DB::transaction(function () use ($loan, $policy, $key) {
                $locked = BookLoan::query()->whereKey($loan->id)->lockForUpdate()->firstOrFail();

                if ($key) {
                    $used = LoanRenewalKey::query()->where('idempotency_key', $key)->lockForUpdate()->first();

                    if ($used) {
                        return $used->book_loan_id === $locked->id ? 'already' : 'key-conflict';
                    }
                }

                if (! in_array($locked->status, ['borrowed', 'overdue'], true)) {
                    return 'closed';
                }

                if ($locked->renewals >= $policy->max_renewals) {
                    return 'limit';
                }

                $base = $locked->due_at && $locked->due_at->isFuture()
                    ? $locked->due_at->copy()
                    : Carbon::today();

                $locked->update([
                    'due_at' => $base->addDays($policy->renewal_days)->toDateString(),
                    'renewals' => $locked->renewals + 1,
                    'status' => 'borrowed',
                    'updated_at' => now(),
                ]);

                if ($key) {
                    LoanRenewalKey::create([
                        'book_loan_id' => $locked->id,
                        'idempotency_key' => $key,
                    ]);
                }

                return 'renewed';
            });
        } catch (QueryException $exception) {
            if ($key && ($used = LoanRenewalKey::query()->where('idempotency_key', $key)->first())) {
                return $this->renewalKeyResponse($used, $loan);
            }

            throw $exception;
        }

        return match ($outcome) {
            'already' => back()->with('success', 'Perpanjangan ini sudah tercatat sebelumnya — tidak ada yang berubah.'),
            'key-conflict' => back()->with('error', 'Kunci idempotensi ini sudah dipakai untuk pinjaman lain.'),
            'closed' => back()->with('error', 'Hanya pinjaman aktif yang bisa diperpanjang.'),
            'limit' => back()->with('error', 'Pinjaman ini sudah mencapai batas perpanjangan.'),
            default => back()->with('success', 'Pinjaman diperpanjang sampai '.$loan->refresh()->due_at?->toDateString().'.'),
        };
    }

    protected function renewalKeyResponse(LoanRenewalKey $used, BookLoan $loan): RedirectResponse
    {
        return $used->book_loan_id === $loan->id
            ? back()->with('success', 'Perpanjangan ini sudah tercatat sebelumnya — tidak ada yang berubah.')
            : back()->with('error', 'Kunci idempotensi ini sudah dipakai untuk pinjaman lain.');
    }

    /**
     * Mark a fine as paid. Calling it again leaves the payment timestamp intact.
     */
    public function payFine(Request $request, BookLoan $loan): RedirectResponse
    {
        abort_unless($this->canAccess($request, $loan->school_id), 403);

        $affected = BookLoan::query()
            ->whereKey($loan->id)
            ->where('fine_amount', '>', 0)
            ->whereNull('fine_paid_at')
            ->update(['fine_paid_at' => now()]);

        return back()->with(
            'success',
            $affected === 1 ? 'Denda ditandai lunas.' : 'Tidak ada denda belum lunas — tidak ada yang berubah.'
        );
    }

    public function policy(Request $request): Response
    {
        $user = $request->user();
        $schools = OptionLists::schools($user);
        $schoolId = (string) ($request->input('school_id') ?: ($user->school_id ?? ($schools[0]['id'] ?? '')));

        abort_if($schoolId === '', 404);
        abort_unless($this->canAccess($request, $schoolId), 403);

        $policy = LibraryPolicy::forSchool($schoolId);

        return Inertia::render('Library/Policy', [
            'schools' => $schools,
            'school_id' => $schoolId,
            'can_manage' => $user->hasPermission('library.manage'),
            'policy' => [
                'loan_days' => $policy->loan_days,
                'renewal_days' => $policy->renewal_days,
                'max_renewals' => $policy->max_renewals,
                'grace_days' => $policy->grace_days,
                'fine_per_day' => (float) $policy->fine_per_day,
                'fine_max' => $policy->fine_max !== null ? (float) $policy->fine_max : null,
            ],
        ]);
    }

    public function updatePolicy(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'school_id' => ['required', 'uuid', 'exists:schools,id'],
            'loan_days' => ['required', 'integer', 'min:1', 'max:365'],
            'renewal_days' => ['required', 'integer', 'min:0', 'max:365'],
            'max_renewals' => ['required', 'integer', 'min:0', 'max:10'],
            'grace_days' => ['required', 'integer', 'min:0', 'max:60'],
            'fine_per_day' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'fine_max' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
        ]);

        $this->ensureRecordScope($request, $data['school_id']);

        LibraryPolicy::updateOrCreate(['school_id' => $data['school_id']], $data);

        return back()->with('success', 'Kebijakan pinjaman disimpan.');
    }

    public function tasks(Request $request): Response
    {
        $user = $request->user();
        $today = Carbon::today();
        $policyCache = [];

        $pending = fn () => BookLoan::query()
            ->visibleTo($user)
            ->with([
                'book:id,title,barcode',
                'member:id,member_code,member_type,student_id,employee_id',
                'member.student:id,full_name,classroom',
                'member.employee:id,full_name',
            ])
            ->whereIn('status', ['borrowed', 'overdue']);

        $map = function ($loans) use (&$policyCache) {
            return $loans->map(function (BookLoan $loan) use (&$policyCache) {
                $policy = $policyCache[$loan->school_id] ??= LibraryPolicy::forSchool($loan->school_id);

                return $this->taskLoanPayload($loan, $policy);
            });
        };

        $dueToday = $map($pending()->whereDate('due_at', $today)->orderBy('due_at')->get());
        $overdue = $map($pending()->whereDate('due_at', '<', $today)->orderBy('due_at')->get());
        $dueSoon = $map($pending()
            ->whereBetween('due_at', [$today->copy()->addDay()->toDateString(), $today->copy()->addDays(7)->toDateString()])
            ->orderBy('due_at')
            ->get());
        $fines = $map(BookLoan::query()
            ->visibleTo($user)
            ->with(['book:id,title,barcode', 'member:id,member_code,student_id,employee_id', 'member.student:id,full_name,classroom', 'member.employee:id,full_name'])
            ->where('fine_amount', '>', 0)
            ->whereNull('fine_paid_at')
            ->orderByDesc('due_at')
            ->get());

        return Inertia::render('Library/Tasks', [
            'due_today' => $dueToday,
            'overdue' => $overdue,
            'due_soon' => $dueSoon,
            'fines' => $fines,
            'counts' => [
                'due_today' => $dueToday->count(),
                'overdue' => $overdue->count(),
                'due_soon' => $dueSoon->count(),
                'fines_total' => (float) $fines->sum('fine'),
            ],
        ]);
    }

    public function reminders(Request $request): Response
    {
        $user = $request->user();
        $policyCache = [];

        $loans = BookLoan::query()
            ->visibleTo($user)
            ->with([
                'book:id,title,barcode',
                'member:id,member_code,member_type,student_id,employee_id',
                'member.student:id,full_name,classroom',
                'member.employee:id,full_name',
            ])
            ->whereIn('status', ['borrowed', 'overdue'])
            ->whereDate('due_at', '<', Carbon::today())
            ->orderBy('due_at')
            ->get();

        $groups = $loans
            ->groupBy(fn (BookLoan $loan) => $loan->member?->student?->classroom ?? 'Staff / no class')
            ->map(function ($items, $classroom) use (&$policyCache) {
                return [
                    'classroom' => $classroom,
                    'loans' => $items->map(function (BookLoan $loan) use (&$policyCache) {
                        $policy = $policyCache[$loan->school_id] ??= LibraryPolicy::forSchool($loan->school_id);

                        return $this->taskLoanPayload($loan, $policy);
                    })->values(),
                ];
            })
            ->values();

        return Inertia::render('Library/Reminders', [
            'groups' => $groups,
            'generated_at' => Carbon::today()->toDateString(),
        ]);
    }

    protected function memberLoanRows($loans): array
    {
        return $loans->map(fn (BookLoan $loan) => [
            'id' => $loan->id,
            'book' => $loan->book?->title,
            'barcode' => $loan->book?->barcode,
            'borrowed_at' => $loan->borrowed_at?->toDateString(),
            'due_at' => $loan->due_at?->toDateString(),
            'returned_at' => $loan->returned_at?->toDateString(),
            'status' => $loan->isOverdue() ? 'overdue' : $loan->status,
            'condition' => $loan->condition_on_return,
            'fine' => (float) $loan->fine_amount,
            'fine_paid' => $loan->fine_paid_at !== null,
            'renewals' => $loan->renewals,
            'recorded_by' => $loan->recorder?->name,
        ])->all();
    }

    protected function taskLoanPayload(BookLoan $loan, LibraryPolicy $policy): array
    {
        return [
            'id' => $loan->id,
            'book' => $loan->book?->title,
            'barcode' => $loan->book?->barcode,
            'member' => $loan->member?->displayName(),
            'member_code' => $loan->member?->member_code,
            'member_type' => $loan->member?->member_type,
            'classroom' => $loan->member?->student?->classroom ?? $loan->member?->employee?->position,
            'due_at' => $loan->due_at?->toDateString(),
            'days_late' => $policy->rawLateDays($loan->due_at),
            'fine' => $loan->outstandingFine(),
            'fine_estimate' => $policy->fineFor($loan->due_at),
            'status' => $loan->isOverdue() ? 'overdue' : $loan->status,
        ];
    }

    public function destroyLoan(Request $request, BookLoan $loan): RedirectResponse
    {
        abort_unless($this->canAccess($request, $loan->school_id), 403);

        if (in_array($loan->status, ['borrowed', 'overdue'], true)) {
            $loan->book?->increment('available_copies');
        }

        $loan->delete();

        return back()->with('success', 'Catatan pinjaman dihapus.');
    }
}
