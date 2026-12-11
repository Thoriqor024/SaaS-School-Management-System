<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\BookLoan;
use App\Models\LibraryMember;
use App\Models\LibraryPolicy;
use App\Models\LoanRenewalKey;
use App\Models\School;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

class LibraryCirculationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::where('email', 'admin@siswahub.test')->firstOrFail());
    }

    private function member(int $headroom = 1): LibraryMember
    {
        $member = LibraryMember::query()
            ->where('status', 'active')
            ->withCount('activeLoans')
            ->firstOrFail();

        if ($member->active_loans_count + $headroom > $member->max_loans) {
            $member->update(['max_loans' => min(20, $member->active_loans_count + $headroom)]);
        }

        return $member;
    }

    private function bookFor(LibraryMember $member, int $copies = 1): Book
    {
        if ($copies > 1) {
            return Book::create([
                'school_id' => $member->school_id,
                'title' => 'Multi-copy title '.Str::upper(Str::random(4)),
                'barcode' => 'BK-TEST-'.Str::upper(Str::random(6)),
                'total_copies' => $copies,
                'available_copies' => $copies,
                'language' => 'Indonesian',
            ]);
        }

        return Book::query()
            ->where('school_id', $member->school_id)
            ->where('available_copies', '>', 0)
            ->whereDoesntHave('activeLoans', fn ($query) => $query->where('library_member_id', $member->id))
            ->firstOrFail();
    }

    /**
     * @return array{0: Book, 1: LibraryMember}
     */
    private function pair(int $headroom = 1): array
    {
        $member = $this->member($headroom);

        return [$this->bookFor($member), $member];
    }

    private function payload(Book $book, LibraryMember $member, string $key, array $overrides = []): array
    {
        return array_merge([
            'book_id' => $book->id,
            'library_member_id' => $member->id,
            'borrowed_at' => now()->toDateString(),
            'due_at' => now()->addDays(14)->toDateString(),
            'idempotency_key' => $key,
        ], $overrides);
    }

    public function test_retrying_the_same_submit_key_creates_one_loan_and_one_decrement(): void
    {
        [$book, $member] = $this->pair();
        $available = $book->available_copies;

        $policy = LibraryPolicy::updateOrCreate(['school_id' => $member->school_id], [
            ...LibraryPolicy::defaults(),
            'loan_days' => 21,
        ]);

        $payload = $this->payload($book, $member, 'issue-key-1', ['due_at' => null]);

        $this->post('/library/loans', $payload)->assertRedirect();
        $this->post('/library/loans', $payload)->assertRedirect();

        $this->assertSame(1, BookLoan::query()
            ->where('book_id', $book->id)
            ->where('library_member_id', $member->id)
            ->whereIn('status', ['borrowed', 'overdue'])
            ->count());

        $this->assertSame($available - 1, $book->refresh()->available_copies);

        $loan = BookLoan::where('idempotency_key', 'issue-key-1')->firstOrFail();
        $this->assertSame(
            Carbon::today()->addDays($policy->loan_days)->toDateString(),
            $loan->due_at->toDateString()
        );
    }

    public function test_a_member_can_borrow_several_copies_of_the_same_title_with_new_keys(): void
    {
        $member = $this->member(2);
        $book = $this->bookFor($member, 3);

        $this->post('/library/loans', $this->payload($book, $member, 'copy-1'))->assertRedirect();
        $this->post('/library/loans', $this->payload($book, $member, 'copy-2'))->assertRedirect();

        $this->assertSame(2, BookLoan::query()
            ->where('book_id', $book->id)
            ->where('library_member_id', $member->id)
            ->whereIn('status', ['borrowed', 'overdue'])
            ->count());

        $this->assertSame(1, (int) $book->refresh()->available_copies);
    }

    public function test_returning_a_loan_twice_restores_stock_once(): void
    {
        [$book, $member] = $this->pair();

        $this->post('/library/loans', $this->payload($book, $member, 'return-key'))->assertRedirect();

        $loan = BookLoan::where('idempotency_key', 'return-key')->firstOrFail();
        $available = $book->refresh()->available_copies;

        $this->post('/library/loans/'.$loan->id.'/return', ['condition' => 'good'])->assertRedirect();
        $this->post('/library/loans/'.$loan->id.'/return', ['condition' => 'good'])->assertRedirect();

        $this->assertSame('returned', $loan->refresh()->status);
        $this->assertSame($available + 1, $book->refresh()->available_copies);
    }

    public function test_an_expired_membership_cannot_borrow(): void
    {
        [$book, $member] = $this->pair();
        $member->update(['expires_at' => now()->subDay()->toDateString()]);

        $this->post('/library/loans', $this->payload($book, $member, 'expired-key'))
            ->assertSessionHas('error');

        $this->assertSame(0, BookLoan::query()
            ->where('book_id', $book->id)
            ->where('library_member_id', $member->id)
            ->whereIn('status', ['borrowed', 'overdue'])
            ->count());

        $this->assertSame($book->available_copies, $book->refresh()->available_copies);
    }

    public function test_a_duplicate_isbn_is_rejected_within_the_same_school(): void
    {
        $school = School::query()->firstOrFail();
        $existing = Book::query()->where('school_id', $school->id)->firstOrFail();
        $existing->update(['isbn' => '978-602-0000-11-1']);

        $this->post('/library/books', [
            'school_id' => $school->id,
            'title' => 'Duplicate ISBN title',
            'isbn' => '9786020000111',
            'total_copies' => 1,
            'available_copies' => 1,
            'language' => 'Indonesian',
        ])->assertSessionHasErrors('isbn');
    }

    public function test_scanning_a_member_card_and_a_book_returns_what_the_desk_needs(): void
    {
        [$book, $member] = $this->pair();

        $scan = $this->get('/library/scan?code='.urlencode($member->member_code))->assertOk();
        $props = $scan->viewData('page')['props'];

        $this->assertSame('member', $props['matched_type']);
        $this->assertSame($member->id, $props['members'][0]['id']);
        $this->assertSame($member->member_code, $props['members'][0]['member_code']);

        $card = $this->get('/library/members/'.$member->id.'/card')->assertOk();
        $cardPage = $card->viewData('page');

        $this->assertSame('Library/Label', $cardPage['component']);
        $this->assertSame($member->member_code, $cardPage['props']['code']);

        $this->post('/library/loans', $this->payload($book, $member, 'scan-key'))->assertRedirect();

        $bookScan = $this->get('/library/scan?code='.urlencode($book->barcode))->assertOk();
        $bookProps = $bookScan->viewData('page')['props'];

        $this->assertSame('book', $bookProps['matched_type']);
        $this->assertTrue(collect($bookProps['books'][0]['active_loans'])
            ->contains(fn ($loan) => $loan['member_code'] === $member->member_code));
    }

    public function test_a_late_return_records_the_policy_fine_and_condition(): void
    {
        [$book, $member] = $this->pair();

        LibraryPolicy::updateOrCreate(['school_id' => $member->school_id], [
            ...LibraryPolicy::defaults(),
            'grace_days' => 1,
            'fine_per_day' => 1000,
        ]);

        $this->post('/library/loans', $this->payload($book, $member, 'late-key', [
            'borrowed_at' => now()->subDays(10)->toDateString(),
            'due_at' => now()->subDays(5)->toDateString(),
        ]))->assertRedirect();

        $loan = BookLoan::where('idempotency_key', 'late-key')->firstOrFail();
        $available = $book->refresh()->available_copies;

        $this->post('/library/loans/'.$loan->id.'/return', ['condition' => 'damaged'])->assertRedirect();

        $loan->refresh();

        $this->assertSame('damaged', $loan->condition_on_return);
        $this->assertSame(4000.0, (float) $loan->fine_amount);
        $this->assertSame($available + 1, $book->refresh()->available_copies);
    }

    public function test_marking_a_loan_lost_keeps_stock_and_is_idempotent(): void
    {
        [$book, $member] = $this->pair();

        $this->post('/library/loans', $this->payload($book, $member, 'lost-key'))->assertRedirect();

        $loan = BookLoan::where('idempotency_key', 'lost-key')->firstOrFail();
        $available = $book->refresh()->available_copies;

        $this->post('/library/loans/'.$loan->id.'/lost', ['replacement_cost' => 50000])->assertRedirect();
        $this->post('/library/loans/'.$loan->id.'/lost', ['replacement_cost' => 99999])->assertRedirect();

        $loan->refresh();

        $this->assertSame('lost', $loan->status);
        $this->assertSame(50000.0, (float) $loan->fine_amount);
        $this->assertNull($loan->returned_at);
        $this->assertSame($available, $book->refresh()->available_copies);

        $this->post('/library/loans/'.$loan->id.'/fine')->assertRedirect();
        $paidAt = $loan->refresh()->fine_paid_at;
        $this->assertNotNull($paidAt);

        $this->post('/library/loans/'.$loan->id.'/fine')->assertRedirect();
        $this->assertEquals($paidAt, $loan->refresh()->fine_paid_at);
    }

    public function test_renewal_extends_once_per_submit_key_and_stops_at_the_limit(): void
    {
        [$book, $member] = $this->pair();

        LibraryPolicy::updateOrCreate(['school_id' => $member->school_id], [
            ...LibraryPolicy::defaults(),
            'renewal_days' => 7,
            'max_renewals' => 1,
        ]);

        $this->post('/library/loans', $this->payload($book, $member, 'renew-loan-key'))->assertRedirect();

        $loan = BookLoan::where('idempotency_key', 'renew-loan-key')->firstOrFail();
        $originalDue = $loan->due_at->copy();

        $this->post('/library/loans/'.$loan->id.'/renew', ['idempotency_key' => 'renew-a'])->assertRedirect();
        $this->assertSame($originalDue->copy()->addDays(7)->toDateString(), $loan->refresh()->due_at->toDateString());
        $this->assertSame(1, $loan->renewals);

        $this->post('/library/loans/'.$loan->id.'/renew', ['idempotency_key' => 'renew-a'])->assertRedirect();
        $this->assertSame($originalDue->copy()->addDays(7)->toDateString(), $loan->refresh()->due_at->toDateString());
        $this->assertSame(1, $loan->renewals);

        $this->post('/library/loans/'.$loan->id.'/renew', ['idempotency_key' => 'renew-b'])
            ->assertSessionHas('error');

        $this->assertSame(1, $loan->refresh()->renewals);
    }

    public function test_replaying_an_older_renewal_key_does_not_extend_again(): void
    {
        [$book, $member] = $this->pair();

        LibraryPolicy::updateOrCreate(['school_id' => $member->school_id], [
            ...LibraryPolicy::defaults(),
            'renewal_days' => 7,
            'max_renewals' => 3,
        ]);

        $this->post('/library/loans', $this->payload($book, $member, 'history-loan'))->assertRedirect();

        $loan = BookLoan::where('idempotency_key', 'history-loan')->firstOrFail();
        $originalDue = $loan->due_at->copy();

        $this->post('/library/loans/'.$loan->id.'/renew', ['idempotency_key' => 'renew-old'])->assertRedirect();
        $this->post('/library/loans/'.$loan->id.'/renew', ['idempotency_key' => 'renew-new'])->assertRedirect();

        $loan->refresh();
        $this->assertSame(2, $loan->renewals);
        $afterTwo = $loan->due_at->copy();
        $this->assertSame($originalDue->copy()->addDays(14)->toDateString(), $afterTwo->toDateString());

        // Replaying the first key must not extend a third time.
        $this->post('/library/loans/'.$loan->id.'/renew', ['idempotency_key' => 'renew-old'])->assertRedirect();

        $loan->refresh();
        $this->assertSame(2, $loan->renewals);
        $this->assertSame($afterTwo->toDateString(), $loan->due_at->toDateString());
        $this->assertSame(2, LoanRenewalKey::where('book_loan_id', $loan->id)->count());
    }

    public function test_a_renewal_key_cannot_be_used_for_a_different_loan(): void
    {
        $member = $this->member(3);
        $bookA = $this->bookFor($member, 2);
        $bookB = $this->bookFor($member, 2);

        LibraryPolicy::updateOrCreate(['school_id' => $member->school_id], [
            ...LibraryPolicy::defaults(),
            'renewal_days' => 7,
            'max_renewals' => 2,
        ]);

        $this->post('/library/loans', $this->payload($bookA, $member, 'loan-a'))->assertRedirect();
        $this->post('/library/loans', $this->payload($bookB, $member, 'loan-b'))->assertRedirect();

        $loanA = BookLoan::where('idempotency_key', 'loan-a')->firstOrFail();
        $loanB = BookLoan::where('idempotency_key', 'loan-b')->firstOrFail();

        $this->post('/library/loans/'.$loanA->id.'/renew', ['idempotency_key' => 'shared-renew'])->assertRedirect();

        $dueB = $loanB->due_at->copy();

        $this->post('/library/loans/'.$loanB->id.'/renew', ['idempotency_key' => 'shared-renew'])
            ->assertSessionHas('error');

        $loanB->refresh();
        $this->assertSame(0, $loanB->renewals);
        $this->assertSame($dueB->toDateString(), $loanB->due_at->toDateString());
    }

    public function test_an_issue_key_cannot_be_reused_for_a_different_book_or_member(): void
    {
        $memberA = $this->member(3);
        $memberB = LibraryMember::query()
            ->where('status', 'active')
            ->where('school_id', $memberA->school_id)
            ->whereKeyNot($memberA->id)
            ->firstOrFail();

        $bookA = $this->bookFor($memberA, 3);
        $bookB = $this->bookFor($memberA, 2);

        $this->post('/library/loans', $this->payload($bookA, $memberA, 'shared-key'))->assertRedirect();

        $this->post('/library/loans', $this->payload($bookB, $memberA, 'shared-key'))
            ->assertSessionHas('error');

        $this->post('/library/loans', $this->payload($bookA, $memberB, 'shared-key'))
            ->assertSessionHas('error');

        $this->assertSame(1, BookLoan::where('idempotency_key', 'shared-key')->count());
        $this->assertSame(2, (int) $bookA->refresh()->available_copies);
        $this->assertSame(2, (int) $bookB->refresh()->available_copies);
        $this->assertSame(0, BookLoan::where('book_id', $bookB->id)->count());
        $this->assertSame(0, BookLoan::where('idempotency_key', 'shared-key')->where('library_member_id', $memberB->id)->count());
    }

    public function test_policy_and_worklist_pages_render_and_policy_saves_once(): void
    {
        $school = School::query()->firstOrFail();

        $this->assertSame('Library/Policy', $this->get('/library/policy')->assertOk()->viewData('page')['component']);
        $this->assertSame('Library/Tasks', $this->get('/library/tasks')->assertOk()->viewData('page')['component']);
        $this->assertSame('Library/Reminders', $this->get('/library/tasks/reminders')->assertOk()->viewData('page')['component']);

        $payload = [
            'school_id' => $school->id,
            'loan_days' => 21,
            'renewal_days' => 7,
            'max_renewals' => 2,
            'grace_days' => 2,
            'fine_per_day' => 500,
            'fine_max' => 10000,
        ];

        $this->put('/library/policy', $payload)->assertRedirect();
        $this->put('/library/policy', $payload)->assertRedirect();

        $this->assertSame(1, LibraryPolicy::where('school_id', $school->id)->count());

        $policy = LibraryPolicy::where('school_id', $school->id)->firstOrFail();
        $this->assertSame(21, $policy->loan_days);
        $this->assertSame(500.0, (float) $policy->fine_per_day);
    }
}
