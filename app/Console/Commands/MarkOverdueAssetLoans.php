<?php

namespace App\Console\Commands;

use App\Models\AssetLoan;
use App\Models\User;
use App\Notifications\AssetLoanOverdue;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class MarkOverdueAssetLoans extends Command
{
    protected $signature = 'assets:mark-overdue';

    protected $description = 'Mark borrowed asset loans past their due date as overdue and notify borrowers and managers.';

    public function handle(): int
    {
        $loans = AssetLoan::query()
            ->where('status', 'borrowed')
            ->whereNotNull('due_at')
            ->whereDate('due_at', '<', Carbon::today())
            ->with(['asset', 'employee', 'student'])
            ->get();

        $managers = User::query()
            ->with('roles.permissions')
            ->get()
            ->filter(fn (User $user) => $user->hasPermission('assets.manage'));

        $count = 0;
        foreach ($loans as $loan) {
            $loan->update(['status' => 'overdue', 'updated_at' => now()]);
            $count++;

            $borrowerUser = null;
            if ($loan->employee_id) {
                $borrowerUser = User::query()->where('employee_id', $loan->employee_id)->first();
            }

            if ($borrowerUser) {
                $borrowerUser->notify(new AssetLoanOverdue($loan));
            }

            $recipients = $managers->filter(function (User $manager) use ($loan) {
                return $manager->hasGroupScope() || $manager->school_id === $loan->school_id;
            });

            foreach ($recipients as $manager) {
                $manager->notify(new AssetLoanOverdue($loan));
            }
        }

        $this->info($count.' asset loan(s) marked overdue.');

        return self::SUCCESS;
    }
}
