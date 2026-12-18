<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\AssetLoan;
use App\Models\Employee;
use Illuminate\Support\Carbon;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AssetLoanTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::where('email', 'admin@siswahub.test')->firstOrFail());
    }

    private function assetAndEmployee(): array
    {
        $asset = Asset::query()->firstOrFail();
        $employee = Employee::query()->where('school_id', $asset->school_id)->first();

        if (! $employee) {
            $employee = Employee::create([
                'school_id' => $asset->school_id,
                'full_name' => 'Test Employee',
                'type' => 'staff',
                'position' => 'Staff',
                'is_active' => true,
            ]);
        }

        return [$asset, $employee];
    }

    public function test_checkout_creates_a_borrowed_loan(): void
    {
        [$asset, $employee] = $this->assetAndEmployee();

        $this->post('/assets/loans', [
            'asset_id' => $asset->id,
            'borrower_type' => 'employee',
            'employee_id' => $employee->id,
            'quantity' => 1,
            'borrowed_at' => now()->toDateString(),
        ])->assertRedirect();

        $this->assertDatabaseHas('asset_loans', [
            'asset_id' => $asset->id,
            'employee_id' => $employee->id,
            'quantity' => 1,
            'status' => 'borrowed',
        ]);
    }

    public function test_checkout_is_rejected_when_quantity_exceeds_availability(): void
    {
        [$asset, $employee] = $this->assetAndEmployee();

        $this->post('/assets/loans', [
            'asset_id' => $asset->id,
            'borrower_type' => 'employee',
            'employee_id' => $employee->id,
            'quantity' => $asset->quantity + 1,
            'borrowed_at' => now()->toDateString(),
        ])->assertSessionHasErrors('quantity');

        $this->assertSame(0, AssetLoan::query()->where('asset_id', $asset->id)->count());
    }

    public function test_returning_a_loan_marks_it_returned(): void
    {
        [$asset, $employee] = $this->assetAndEmployee();

        $this->post('/assets/loans', [
            'asset_id' => $asset->id,
            'borrower_type' => 'employee',
            'employee_id' => $employee->id,
            'quantity' => 1,
            'borrowed_at' => now()->toDateString(),
        ])->assertRedirect();

        $loan = AssetLoan::query()->where('asset_id', $asset->id)->firstOrFail();

        $this->post('/assets/loans/'.$loan->id.'/return', [
            'condition' => 'good',
        ])->assertRedirect();

        $loan->refresh();
        $this->assertSame('returned', $loan->status);
        $this->assertNotNull($loan->returned_at);
    }

    public function test_mark_overdue_command_marks_past_due_loans_and_notifies(): void
    {
        [$asset, $employee] = $this->assetAndEmployee();

        $this->post('/assets/loans', [
            'asset_id' => $asset->id,
            'borrower_type' => 'employee',
            'employee_id' => $employee->id,
            'quantity' => 1,
            'borrowed_at' => now()->subDays(2)->toDateString(),
            'due_at' => now()->subDay()->toDateString(),
        ])->assertRedirect();

        $loan = AssetLoan::query()->where('asset_id', $asset->id)->firstOrFail();

        $before = \Illuminate\Support\Facades\DB::table('notifications')->count();

        $this->artisan('assets:mark-overdue')
            ->assertExitCode(0)
            ->expectsOutput('1 asset loan(s) marked overdue.');

        $loan->refresh();
        $this->assertSame('overdue', $loan->status);

        $this->assertGreaterThan($before, \Illuminate\Support\Facades\DB::table('notifications')->count());

        // Running again is a no-op because the loan is already overdue.
        $this->artisan('assets:mark-overdue')
            ->assertExitCode(0)
            ->expectsOutput('0 asset loan(s) marked overdue.');
    }
}