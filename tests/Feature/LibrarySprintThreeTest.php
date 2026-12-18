<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\LibraryMember;
use App\Models\School;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LibrarySprintThreeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::where('email', 'admin@siswahub.test')->firstOrFail());
    }

    public function test_csv_import_adds_books_and_reimporting_the_same_file_creates_no_duplicates(): void
    {
        $school = School::query()->firstOrFail();

        $csv = implode("\n", [
            'title,author,isbn,barcode,total_copies',
            'Buku Impor Satu,Penulis A,9780306406157,,3',
            'Buku Impor Dua,Penulis B,,BK-IMPORT-2,2',
        ]);

        $this->post('/library/import', [
            'school_id' => $school->id,
            'file' => UploadedFile::fake()->createWithContent('books.csv', $csv),
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertDatabaseHas('books', [
            'school_id' => $school->id,
            'title' => 'Buku Impor Satu',
            'isbn' => '9780306406157',
            'total_copies' => 3,
        ]);
        $this->assertDatabaseHas('books', [
            'school_id' => $school->id,
            'title' => 'Buku Impor Dua',
            'barcode' => 'BK-IMPORT-2',
            'total_copies' => 2,
        ]);

        $this->post('/library/import', [
            'school_id' => $school->id,
            'file' => UploadedFile::fake()->createWithContent('books.csv', $csv),
        ])->assertRedirect();

        $this->assertSame(2, Book::whereIn('title', ['Buku Impor Satu', 'Buku Impor Dua'])->count());
        $this->assertSame(1, Book::where('isbn', '9780306406157')->count());
    }

    public function test_xlsx_import_adds_books_and_skips_duplicates(): void
    {
        $school = School::query()->firstOrFail();
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::OVERWRITE);
        $zip->addFromString('xl/sharedStrings.xml', '<?xml version="1.0" encoding="UTF-8"?>'
            .'<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<si><t>title</t></si><si><t>author</t></si><si><t>barcode</t></si><si><t>total_copies</t></si>'
            .'<si><t>Buku Excel Satu</t></si><si><t>Penulis X</t></si><si><t>Buku Excel Dua</t></si>'
            .'<si><t>Penulis Y</t></si><si><t>BK-XLSX-1</t></si><si><t>BK-XLSX-2</t></si></sst>');
        $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0" encoding="UTF-8"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
            .'<row r="1"><c r="A1" t="s"><v>0</v></c><c r="B1" t="s"><v>1</v></c><c r="C1" t="s"><v>2</v></c><c r="D1" t="s"><v>3</v></c></row>'
            .'<row r="2"><c r="A2" t="s"><v>4</v></c><c r="B2" t="s"><v>5</v></c><c r="C2" t="s"><v>8</v></c><c r="D2"><v>4</v></c></row>'
            .'<row r="3"><c r="A3" t="s"><v>6</v></c><c r="B3" t="s"><v>7</v></c><c r="C3" t="s"><v>9</v></c><c r="D3"><v>2</v></c></row>'
            .'<row r="4"><c r="A4" t="inlineStr"><is><t>Duplikat</t></is></c><c r="C4"><v>BK-XLSX-1</v></c><c r="D4"><v>1</v></c></row>'
            .'</sheetData></worksheet>');
        $zip->close();
        $bytes = file_get_contents($path);
        unlink($path);

        $upload = fn () => UploadedFile::fake()
            ->createWithContent('books.xlsx', $bytes)
            ->mimeType('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $this->post('/library/import', ['school_id' => $school->id, 'file' => $upload()])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('books', ['title' => 'Buku Excel Satu', 'author' => 'Penulis X', 'barcode' => 'BK-XLSX-1', 'total_copies' => 4, 'available_copies' => 4]);
        $this->assertDatabaseHas('books', ['title' => 'Buku Excel Dua', 'barcode' => 'BK-XLSX-2', 'total_copies' => 2]);
        $this->assertSame(0, Book::where('title', 'Duplikat')->count());

        $this->post('/library/import', ['school_id' => $school->id, 'file' => $upload()])->assertRedirect();
        $this->assertSame(2, Book::whereIn('title', ['Buku Excel Satu', 'Buku Excel Dua'])->count());
    }

    public function test_import_page_renders_and_the_csv_template_downloads(): void
    {
        $this->assertSame('Library/Import', $this->get('/library/import')->assertOk()->viewData('page')['component']);

        $response = $this->get('/library/import/template')->assertOk();
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('content-type'));
        $this->assertStringContainsString('library-books-template.csv', (string) $response->headers->get('content-disposition'));
    }

    public function test_isbn_import_skips_titles_already_in_the_catalog_on_a_second_run(): void
    {
        Http::fake(function ($request) {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
            $isbn = str_replace('ISBN:', '', (string) ($query['bibkeys'] ?? ''));

            return Http::response([
                'ISBN:'.$isbn => [
                    'title' => 'Judul '.$isbn,
                    'authors' => [['name' => 'Penulis Uji']],
                    'publishers' => [['name' => 'Penerbit Uji']],
                    'publish_date' => '2021',
                ],
            ]);
        });

        $school = School::query()->firstOrFail();
        $isbns = "9780306406157\n9783161484100";

        $this->post('/library/import/isbns', [
            'school_id' => $school->id,
            'isbns' => $isbns,
            'total_copies' => 2,
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame(2, Book::whereIn('isbn', ['9780306406157', '9783161484100'])->count());
        $this->assertDatabaseHas('books', ['isbn' => '9783161484100', 'total_copies' => 2, 'available_copies' => 2]);

        $this->post('/library/import/isbns', [
            'school_id' => $school->id,
            'isbns' => $isbns,
            'total_copies' => 2,
        ])->assertRedirect()->assertSessionHas('error');

        $this->assertSame(2, Book::whereIn('isbn', ['9780306406157', '9783161484100'])->count());
    }

    public function test_book_and_member_detail_pages_show_loan_history_with_staff_audit(): void
    {
        $admin = User::where('email', 'admin@siswahub.test')->firstOrFail();
        $member = LibraryMember::query()
            ->where('status', 'active')
            ->withCount('activeLoans')
            ->firstOrFail();
        $member->update(['max_loans' => min(20, $member->active_loans_count + 1)]);

        $book = Book::create([
            'school_id' => $member->school_id,
            'title' => 'Buku Detail Uji',
            'barcode' => 'BK-DETAIL-1',
            'total_copies' => 1,
            'available_copies' => 1,
            'language' => 'Indonesian',
        ]);

        $this->post('/library/loans', [
            'book_id' => $book->id,
            'library_member_id' => $member->id,
            'borrowed_at' => now()->toDateString(),
            'due_at' => now()->addDays(14)->toDateString(),
            'idempotency_key' => 'detail-loan',
        ])->assertRedirect();

        $bookPage = $this->get('/library/books/'.$book->id)->assertOk()->viewData('page');
        $this->assertSame('Library/BookDetail', $bookPage['component']);
        $this->assertCount(1, $bookPage['props']['active_loans']);
        $this->assertSame($admin->name, $bookPage['props']['active_loans'][0]['recorded_by']);
        $this->assertSame($member->displayName(), $bookPage['props']['active_loans'][0]['member']);

        $memberPage = $this->get('/library/members/'.$member->id)->assertOk()->viewData('page');
        $this->assertSame('Library/MemberDetail', $memberPage['component']);
        $row = collect($memberPage['props']['active_loans'])->firstWhere('book', 'Buku Detail Uji');
        $this->assertNotNull($row);
        $this->assertSame($admin->name, $row['recorded_by']);
    }

    public function test_expiring_memberships_is_idempotent(): void
    {
        $member = LibraryMember::query()->where('status', 'active')->firstOrFail();
        $member->update(['expires_at' => today()->subDay()]);

        $due = LibraryMember::query()
            ->where('status', 'active')
            ->whereNotNull('expires_at')
            ->whereDate('expires_at', '<', today())
            ->count();

        $this->artisan('library:expire-memberships')
            ->assertExitCode(0)
            ->expectsOutput($due.' membership(s) expired.');

        $this->assertSame('expired', $member->refresh()->status);

        $this->artisan('library:expire-memberships')
            ->assertExitCode(0)
            ->expectsOutput('0 membership(s) expired.');
    }
}
