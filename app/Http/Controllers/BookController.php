<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Models\BookCategory;
use App\Models\BookLoan;
use App\Support\BookMetadata;
use App\Support\Isbn;
use App\Support\OptionLists;
use App\Support\XlsxReader;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BookController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $search = trim((string) $request->input('search'));

        $books = Book::query()
            ->visibleTo($user)
            ->with(['category:id,name', 'branch:id,name'])
            ->withCount(['activeLoans'])
            ->when($search !== '', fn ($q) => $q->where(fn ($inner) => $inner
                ->where('title', 'like', "%{$search}%")
                ->orWhere('author', 'like', "%{$search}%")
                ->orWhere('isbn', 'like', "%{$search}%")
                ->orWhere('barcode', 'like', "%{$search}%")))
            ->when($request->input('book_category_id'), fn ($q, $v) => $q->where('book_category_id', $v))
            ->when($request->input('school_id'), fn ($q, $v) => $q->where('school_id', $v))
            ->orderBy('title')
            ->paginate(10)
            ->withQueryString();

        $base = Book::query()->visibleTo($user);

        return Inertia::render('Library/Books', [
            'books' => $books,
            'categories' => BookCategory::orderBy('name')->get(['id', 'name', 'code']),
            'schools' => OptionLists::schools($user),
            'branches' => OptionLists::branches($user),
            'filters' => $request->only(['search', 'book_category_id', 'school_id']),
            'counts' => [
                'titles' => (clone $base)->count(),
                'copies' => (int) (clone $base)->sum('total_copies'),
                'available' => (int) (clone $base)->sum('available_copies'),
                'on_loan' => (int) (clone $base)->sum('total_copies') - (int) (clone $base)->sum('available_copies'),
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        $prefill = [];
        $isbn = Isbn::toIsbn13($request->input('isbn')) ?? Isbn::candidate($request->input('isbn'));

        if ($isbn) {
            $prefill = BookMetadata::forIsbn($isbn) ?? [];
            $prefill['isbn'] = $isbn;
        }

        return Inertia::render('Library/BookForm', [
            'book' => null,
            'prefill' => $prefill,
            'categories' => BookCategory::orderBy('name')->get(['id', 'name']),
            'schools' => OptionLists::schools($request->user()),
            'branches' => OptionLists::branches($request->user()),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $this->ensureRecordScope($request, $data['school_id'], $data['branch_id'] ?? null);
        Book::create($data);

        return redirect()->route('library.books.index')->with('success', 'Buku "'.$data['title'].'" ditambahkan ke katalog.');
    }

    public function show(Request $request, Book $book): Response
    {
        abort_unless($this->canAccess($request, $book->school_id), 403);

        $book->load(['category:id,name', 'branch:id,name']);

        $active = BookLoan::query()
            ->where('book_id', $book->id)
            ->whereIn('status', ['borrowed', 'overdue'])
            ->with(['member.student:id,full_name,classroom', 'member.employee:id,full_name', 'recorder:id,name'])
            ->orderBy('due_at')
            ->get();

        $history = BookLoan::query()
            ->where('book_id', $book->id)
            ->with(['member.student:id,full_name', 'member.employee:id,full_name', 'recorder:id,name'])
            ->latest('borrowed_at')
            ->limit(50)
            ->get();

        return Inertia::render('Library/BookDetail', [
            'book' => [
                'id' => $book->id,
                'title' => $book->title,
                'author' => $book->author,
                'publisher' => $book->publisher,
                'published_year' => $book->published_year,
                'isbn' => $book->isbn,
                'barcode' => $book->barcode,
                'category' => $book->category?->name,
                'branch' => $book->branch?->name,
                'shelf_location' => $book->shelf_location,
                'language' => $book->language,
                'total_copies' => $book->total_copies,
                'available_copies' => $book->available_copies,
                'description' => $book->description,
            ],
            'active_loans' => $this->loanRows($active),
            'history' => $this->loanRows($history),
            'can_manage' => $request->user()->hasPermission('library.manage'),
        ]);
    }

    public function edit(Request $request, Book $book): Response
    {
        abort_unless($this->canAccess($request, $book->school_id), 403);

        return Inertia::render('Library/BookForm', [
            'book' => $book,
            'prefill' => [],
            'categories' => BookCategory::orderBy('name')->get(['id', 'name']),
            'schools' => OptionLists::schools($request->user()),
            'branches' => OptionLists::branches($request->user()),
        ]);
    }

    public function update(Request $request, Book $book): RedirectResponse
    {
        abort_unless($this->canAccess($request, $book->school_id), 403);

        $data = $this->validated($request, $book);
        $this->ensureRecordScope($request, $data['school_id'], $data['branch_id'] ?? null);
        $book->update($data);

        return redirect()->route('library.books.index')->with('success', 'Buku diperbarui.');
    }

    public function destroy(Request $request, Book $book): RedirectResponse
    {
        abort_unless($this->canAccess($request, $book->school_id), 403);

        if ($book->activeLoans()->exists()) {
            return back()->with('error', 'Buku ini masih dipinjam.');
        }

        $book->delete();

        return redirect()->route('library.books.index')->with('success', 'Buku dihapus dari katalog.');
    }

    public function categories(Request $request): Response
    {
        $categories = BookCategory::query()->withCount('books')->orderBy('name')->get()
            ->map(fn (BookCategory $category) => [...$category->only(['id', 'name', 'code', 'description']), 'books_count' => $category->books_count]);

        return Inertia::render('Library/Categories', [
            'categories' => $categories,
            'canManage' => $request->user()->hasPermission('library.manage'),
        ]);
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'code' => ['required', 'string', 'max:24', 'unique:book_categories,code'],
            'description' => ['nullable', 'string', 'max:255'],
        ]);

        BookCategory::create($data);

        return back()->with('success', 'Kategori buku dibuat.');
    }

    public function updateCategory(Request $request, BookCategory $category): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'code' => ['required', 'string', 'max:24', Rule::unique('book_categories', 'code')->ignore($category->id)],
            'description' => ['nullable', 'string', 'max:255'],
        ]);

        $category->update($data);

        return back()->with('success', 'Kategori buku diperbarui.');
    }

    public function destroyCategory(BookCategory $category): RedirectResponse
    {
        if ($category->books()->exists()) {
            return back()->with('error', 'Pindahkan buku di kategori ini sebelum menghapusnya.');
        }

        $category->delete();

        return back()->with('success', 'Kategori buku dihapus.');
    }

    public function importForm(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Library/Import', [
            'schools' => OptionLists::schools($user),
            'branches' => OptionLists::branches($user),
            'categories' => BookCategory::orderBy('name')->get(['id', 'name', 'code']),
        ]);
    }

    /**
     * Excel (.xlsx) or CSV import. Re-uploading the same file is safe: rows whose
     * barcode or ISBN already exist are skipped instead of creating duplicates.
     */
    public function import(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'school_id' => ['required', 'uuid', 'exists:schools,id'],
            'branch_id' => ['nullable', 'uuid', 'exists:branches,id'],
            'file' => ['required', 'file', 'mimes:csv,txt,xlsx', 'max:2048'],
        ]);

        $this->ensureRecordScope($request, $data['school_id'], $data['branch_id'] ?? null);

        $file = $request->file('file');

        try {
            $rows = strtolower($file->getClientOriginalExtension()) === 'xlsx'
                ? XlsxReader::rows($file->getRealPath())
                : $this->readCsvRows($file->getRealPath());
        } catch (\RuntimeException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        $header = array_shift($rows);
        $columns = array_map(fn ($value) => strtolower(trim((string) $value)), $header ?: []);

        if (! in_array('title', $columns, true)) {
            return back()->with('error', 'File harus memiliki kolom "title". Unduh templat untuk format yang diharapkan.');
        }

        $index = array_flip($columns);
        $categoryByName = BookCategory::query()->get(['id', 'name', 'code'])
            ->flatMap(fn (BookCategory $category) => [
                strtolower($category->name) => $category->id,
                strtolower($category->code) => $category->id,
            ])
            ->all();

        $created = 0;
        $skipped = 0;
        $failed = 0;
        $problems = [];
        $seenBarcodes = [];
        $seenIsbns = [];
        $row = 1;

        foreach ($rows as $line) {
            $row++;

            if ($row > 2001) {
                $problems[] = 'Dihentikan setelah 2000 baris.';
                break;
            }

            if (implode('', array_map(fn ($value) => trim((string) $value), $line)) === '') {
                continue;
            }

            $value = fn (string $key) => isset($index[$key], $line[$index[$key]])
                ? trim((string) $line[$index[$key]])
                : '';

            $title = $value('title');

            if ($title === '') {
                $failed++;
                $problems[] = "Baris {$row}: judul wajib diisi.";
                continue;
            }

            $barcode = $value('barcode');
            $isbn = Isbn::normalize($value('isbn'));

            if ($barcode !== '' && (isset($seenBarcodes[$barcode]) || Book::query()->where('barcode', $barcode)->exists())) {
                $skipped++;
                continue;
            }

            if ($isbn !== '' && (isset($seenIsbns[$isbn]) || Book::query()
                ->where('school_id', $data['school_id'])
                ->whereRaw("REPLACE(REPLACE(isbn, '-', ''), ' ', '') = ?", [$isbn])
                ->exists())) {
                $skipped++;
                continue;
            }

            if ($barcode === '') {
                $barcode = $this->uniqueBarcode();
            }

            $total = $value('total_copies') !== '' ? (int) $value('total_copies') : 1;
            $total = max(1, min($total, 9999));
            $available = $value('available_copies') !== '' ? (int) $value('available_copies') : $total;
            $available = max(0, min($available, $total));
            $year = $value('published_year') !== '' ? (int) $value('published_year') : null;
            $year = $year !== null && $year >= 1500 && $year <= 2100 ? $year : null;

            try {
                Book::create([
                    'school_id' => $data['school_id'],
                    'branch_id' => $data['branch_id'] ?? null,
                    'book_category_id' => $categoryByName[strtolower($value('category'))] ?? null,
                    'title' => Str::limit($title, 180, ''),
                    'author' => $value('author') ?: null,
                    'publisher' => $value('publisher') ?: null,
                    'published_year' => $year,
                    'isbn' => $isbn ?: null,
                    'barcode' => $barcode,
                    'shelf_location' => $value('shelf_location') ?: null,
                    'language' => $value('language') ?: 'Indonesian',
                    'total_copies' => $total,
                    'available_copies' => $available,
                ]);

                $created++;
                $seenBarcodes[$barcode] = true;

                if ($isbn !== '') {
                    $seenIsbns[$isbn] = true;
                }
            } catch (\Throwable) {
                $failed++;
                $problems[] = "Baris {$row}: gagal disimpan.";
            }
        }

        $summary = "Berhasil mengimpor {$created} buku, melewati {$skipped} duplikat, {$failed} baris gagal.";

        if ($problems !== []) {
            $summary .= ' '.implode(' ', array_slice($problems, 0, 3));
        }

        return back()->with($created > 0 ? 'success' : 'error', $summary);
    }

    /**
     * Add titles from a pasted or scanned list of ISBNs, one per line. Re-running
     * the same list only adds ISBNs that are still missing from the school.
     */
    public function importIsbns(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'school_id' => ['required', 'uuid', 'exists:schools,id'],
            'branch_id' => ['nullable', 'uuid', 'exists:branches,id'],
            'isbns' => ['required', 'string', 'max:5000'],
            'total_copies' => ['nullable', 'integer', 'min:1', 'max:9999'],
        ]);

        $this->ensureRecordScope($request, $data['school_id'], $data['branch_id'] ?? null);

        $isbns = collect(preg_split('/[\s,;]+/', $data['isbns']))
            ->map(fn ($value) => Isbn::toIsbn13($value) ?? Isbn::candidate($value))
            ->filter()
            ->unique()
            ->take(50)
            ->values();

        $total = max(1, (int) ($data['total_copies'] ?? 1));
        $created = 0;
        $skipped = 0;
        $failed = 0;

        foreach ($isbns as $isbn) {
            $exists = Book::query()
                ->where('school_id', $data['school_id'])
                ->whereRaw("REPLACE(REPLACE(isbn, '-', ''), ' ', '') = ?", [$isbn])
                ->exists();

            if ($exists) {
                $skipped++;
                continue;
            }

            $metadata = BookMetadata::forIsbn($isbn);

            if (! $metadata) {
                $failed++;
                continue;
            }

            Book::create([
                'school_id' => $data['school_id'],
                'branch_id' => $data['branch_id'] ?? null,
                'title' => Str::limit($metadata['title'], 180, ''),
                'author' => $metadata['author'] ? Str::limit($metadata['author'], 120, '') : null,
                'publisher' => $metadata['publisher'] ? Str::limit($metadata['publisher'], 120, '') : null,
                'published_year' => $metadata['published_year'],
                'isbn' => $isbn,
                'barcode' => $this->uniqueBarcode(),
                'language' => 'Indonesian',
                'total_copies' => $total,
                'available_copies' => $total,
                'description' => $metadata['description'],
            ]);

            $created++;
        }

        $summary = "Menambahkan {$created} judul dari ISBN, melewati {$skipped} yang sudah ada di katalog, {$failed} tidak ditemukan.";

        return back()->with($created > 0 ? 'success' : 'error', $summary);
    }

    public function importTemplate(): StreamedResponse
    {
        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            \App\Support\Csv::write($out, ['title', 'author', 'publisher', 'published_year', 'isbn', 'barcode', 'category', 'shelf_location', 'language', 'total_copies', 'available_copies'], ',', '"', '');
            \App\Support\Csv::write($out, ['Contoh Buku', 'Nama Penulis', 'Penerbit', 2024, '9786020000000', '', 'Fiction', 'A-01', 'Indonesian', 3, 3], ',', '"', '');
            fclose($out);
        }, 'library-books-template.csv', ['Content-Type' => 'text/csv']);
    }

    /** @return array<int, array<int, string|null>> */
    protected function readCsvRows(string $path): array
    {
        $handle = fopen($path, 'r');

        if (! $handle) {
            throw new \RuntimeException('File yang diunggah tidak dapat dibaca.');
        }

        $rows = [];

        while (($line = fgetcsv($handle, null, ',', '"', '')) !== false) {
            $rows[] = $line;
        }

        fclose($handle);

        return $rows;
    }

    protected function uniqueBarcode(): string
    {
        do {
            $barcode = 'BK-'.strtoupper(Str::random(8));
        } while (Book::query()->where('barcode', $barcode)->exists());

        return $barcode;
    }

    protected function loanRows($loans): array
    {
        return $loans->map(fn (BookLoan $loan) => [
            'id' => $loan->id,
            'member' => $loan->member?->displayName(),
            'member_code' => $loan->member?->member_code,
            'classroom' => $loan->member?->student?->classroom,
            'borrowed_at' => $loan->borrowed_at?->toDateString(),
            'due_at' => $loan->due_at?->toDateString(),
            'returned_at' => $loan->returned_at?->toDateString(),
            'condition' => $loan->condition_on_return,
            'status' => $loan->isOverdue() ? 'overdue' : $loan->status,
            'fine' => (float) $loan->fine_amount,
            'fine_paid' => $loan->fine_paid_at !== null,
            'renewals' => $loan->renewals,
            'recorded_by' => $loan->recorder?->name,
        ])->all();
    }

    protected function validated(Request $request, ?Book $book = null): array
    {
        $data = $request->validate([
            'school_id' => ['required', 'uuid', 'exists:schools,id'],
            'branch_id' => ['nullable', 'uuid', 'exists:branches,id'],
            'book_category_id' => ['nullable', 'uuid', 'exists:book_categories,id'],
            'title' => ['required', 'string', 'max:180'],
            'author' => ['nullable', 'string', 'max:120'],
            'publisher' => ['nullable', 'string', 'max:120'],
            'published_year' => ['nullable', 'integer', 'min:1500', 'max:2100'],
            'isbn' => ['nullable', 'string', 'max:32', function (string $attribute, mixed $value, \Closure $fail) use ($request, $book) {
                $normalized = Isbn::normalize($value);

                if ($normalized === '') {
                    return;
                }

                $duplicate = Book::query()
                    ->where('school_id', $request->input('school_id'))
                    ->when($book, fn ($query) => $query->whereKeyNot($book->id))
                    ->whereRaw("REPLACE(REPLACE(isbn, '-', ''), ' ', '') = ?", [$normalized])
                    ->exists();

                if ($duplicate) {
                    $fail('Buku lain di sekolah ini sudah memakai ISBN tersebut.');
                }
            }],
            'barcode' => ['nullable', 'string', 'max:64', Rule::unique('books', 'barcode')->ignore($book?->id)],
            'shelf_location' => ['nullable', 'string', 'max:60'],
            'language' => ['nullable', 'string', 'max:24'],
            'total_copies' => ['required', 'integer', 'min:1', 'max:9999'],
            'available_copies' => ['required', 'integer', 'min:0', 'max:9999'],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);

        $data['available_copies'] = min($data['available_copies'], $data['total_copies']);
        $data['barcode'] = ($data['barcode'] ?? null) ?: 'BK-'.strtoupper(Str::random(8));

        return $data;
    }
}
