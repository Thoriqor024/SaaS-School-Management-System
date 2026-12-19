<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\Book;
use App\Models\BookLoan;
use App\Models\LibraryMember;
use App\Models\LibraryPolicy;
use App\Support\BookMetadata;
use App\Support\Isbn;
use App\Support\Media;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class LabelController extends Controller
{
    public function book(Request $request, Book $book): Response
    {
        abort_unless($this->canAccess($request, $book->school_id), 403);

        return $this->label(
            code: $book->barcode ?: $book->id,
            title: $book->title,
            subtitle: $book->author ?: 'Koleksi perpustakaan',
            lines: [
                $book->category?->name,
                $book->isbn ? 'ISBN '.$book->isbn : null,
                $book->total_copies.' eksemplar',
                $book->published_year ? 'Terbit '.$book->published_year : null,
                $book->shelf_location ? 'Rak '.$book->shelf_location : null,
            ],
            backUrl: '/library/books',
            backLabel: 'Kembali ke katalog',
        );
    }

    public function member(Request $request, LibraryMember $member): Response
    {
        abort_unless($this->canAccess($request, $member->school_id), 403);

        return $this->label(
            code: $member->member_code,
            title: $member->displayName(),
            subtitle: $member->student?->classroom ?? $member->employee?->position ?? 'Anggota '.strtolower($member->member_type === 'student' ? 'Siswa' : 'Pegawai'),
            lines: [
                'Anggota perpustakaan',
                $member->status === 'active' ? 'Aktif' : 'Ditangguhkan',
                $member->expires_at ? 'Berlaku sampai '.$member->expires_at->toDateString() : null,
            ],
            backUrl: '/library/members',
            backLabel: 'Kembali ke anggota',
        );
    }

    public function asset(Request $request, Asset $asset): Response
    {
        abort_unless($this->canAccess($request, $asset->school_id), 403);

        return $this->label(
            code: $asset->asset_code,
            title: $asset->name,
            subtitle: $asset->category?->name ?: 'Aset fisik',
            lines: [
                $asset->location,
                $asset->branch?->name,
                $asset->quantity.' '.$asset->unit,
            ],
            backUrl: '/assets',
            backLabel: 'Kembali ke aset',
        );
    }

    /**
     * Scanner landing page: accepts a scanned barcode / QR payload and shows matches.
     */
    public function scan(Request $request): Response
    {
        $raw = trim((string) $request->input('code'));
        $code = Isbn::normalizeCode($raw);
        $isbn = Isbn::candidate($code);
        $user = $request->user();

        $books = collect();
        $members = collect();
        $assets = collect();

        if ($code !== '') {
            $codes = array_values(array_unique(array_filter([$code, $raw, $isbn])));
            $digits = Isbn::normalize($code);

            $books = Book::query()
                ->visibleTo($user)
                ->with(['category:id,name', 'branch:id,name'])
                ->where(function ($query) use ($codes, $digits) {
                    $query->whereIn('barcode', $codes)->orWhereIn('isbn', $codes);

                    if ($digits !== '') {
                        // Stored ISBNs are often printed with hyphens or spaces.
                        $query->orWhereRaw("REPLACE(REPLACE(isbn, '-', ''), ' ', '') = ?", [$digits]);
                    }
                })
                ->limit(10)
                ->get()
                ->map(fn (Book $book) => [
                    'id' => $book->id,
                    'title' => $book->title,
                    'author' => $book->author,
                    'publisher' => $book->publisher,
                    'published_year' => $book->published_year,
                    'isbn' => $book->isbn,
                    'barcode' => $book->barcode,
                    'shelf_location' => $book->shelf_location,
                    'category' => $book->category?->name,
                    'branch' => $book->branch?->name,
                    'available_copies' => $book->available_copies,
                    'total_copies' => $book->total_copies,
                    'active_loans' => $book->activeLoans()
                        ->with(['member.student:id,full_name', 'member.employee:id,full_name'])
                        ->orderBy('due_at')
                        ->get()
                        ->map(fn (BookLoan $loan) => [
                            'id' => $loan->id,
                            'member' => $loan->member?->displayName() ?? 'Anggota tidak diketahui',
                            'member_code' => $loan->member?->member_code,
                            'due_at' => $loan->due_at?->toDateString(),
                            'overdue' => $loan->isOverdue(),
                        ]),
                ]);

            $members = LibraryMember::query()
                ->visibleTo($user)
                ->with(['student:id,full_name,classroom', 'employee:id,full_name,position', 'branch:id,name'])
                ->withCount(['activeLoans'])
                ->where(fn ($query) => $query
                    ->where('member_code', $code)
                    ->orWhereHas('student', fn ($student) => $student->where('nisn', $code)->orWhere('nis', $code)))
                ->limit(5)
                ->get()
                ->map(fn (LibraryMember $member) => [
                    'id' => $member->id,
                    'member_code' => $member->member_code,
                    'name' => $member->displayName(),
                    'member_type' => $member->member_type,
                    'classroom' => $member->student?->classroom,
                    'branch' => $member->branch?->name,
                    'status' => $member->status,
                    'expires_at' => $member->expires_at?->toDateString(),
                    'max_loans' => $member->max_loans,
                    'active_loans' => $member->active_loans_count,
                ]);

            $assets = Asset::query()
                ->visibleTo($user)
                ->with(['category:id,name', 'branch:id,name'])
                ->whereIn('asset_code', $codes)
                ->limit(10)
                ->get()
                ->map(fn (Asset $asset) => [
                    'id' => $asset->id,
                    'name' => $asset->name,
                    'asset_code' => $asset->asset_code,
                    'category' => $asset->category?->name,
                    'branch' => $asset->branch?->name,
                    'condition' => $asset->condition,
                    'status' => $asset->status,
                    'quantity' => $asset->quantity,
                    'unit' => $asset->unit,
                ]);

        }

        $matchedType = $books->isNotEmpty() ? 'book' : ($members->isNotEmpty() ? 'member' : ($assets->isNotEmpty() ? 'asset' : null));

        return Inertia::render('Library/Scan', [
            'code' => $code,
            'isbn' => $isbn,
            'matched_type' => $matchedType,
            'books' => $books,
            'members' => $members,
            'assets' => $assets,
            'default_due_date' => Carbon::today()
                ->addDays(LibraryPolicy::forSchool($user->school_id)->loan_days)
                ->toDateString(),
            'canManageBooks' => $user->hasPermission('library.manage'),
            'canManageAssets' => $user->hasPermission('assets.manage'),
        ]);
    }

    /**
     * JSON ISBN metadata lookup used by the scanner page, so the page renders
     * immediately while the provider is queried in the background.
     */
    public function isbnMetadata(Request $request): JsonResponse
    {
        $isbn = Isbn::toIsbn13($request->input('isbn')) ?? Isbn::candidate($request->input('isbn'));

        return response()->json([
            'isbn' => $isbn,
            'metadata' => $isbn ? BookMetadata::forIsbn($isbn) : null,
        ]);
    }

    protected function label(string $code, string $title, string $subtitle, array $lines, string $backUrl, string $backLabel): Response
    {
        return Inertia::render('Library/Label', [
            'title' => $title,
            'subtitle' => $subtitle,
            'lines' => array_values(array_filter($lines)),
            'code' => $code,
            'barcode' => Media::barcodeSvg($code),
            'qr' => Media::qrSvg($code),
            'backUrl' => $backUrl,
            'backLabel' => $backLabel,
        ]);
    }
}
