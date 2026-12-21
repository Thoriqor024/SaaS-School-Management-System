<?php

namespace App\Console\Commands;

use App\Models\BookLoan;
use App\Models\CafeteriaInventoryItem;
use App\Models\Immunization;
use App\Models\Medicine;
use App\Models\User;
use App\Notifications\ExpiringInventory;
use App\Notifications\ExpiringMedicine;
use App\Notifications\ImmunizationDue;
use App\Notifications\LowStockInventory;
use App\Notifications\LowStockMedicine;
use App\Notifications\OverdueLibraryLoan;
use Illuminate\Console\Command;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;

class GenerateAlerts extends Command
{
    protected $signature = 'alerts:generate';

    protected $description = 'Generate in-app alerts for low stock, near-expiry items and overdue library loans.';

    public function handle(): int
    {
        $today = today();
        $soon = $today->copy()->addDays(30);
        $count = 0;

        $users = User::with('roles.permissions')->get();
        $managers = [
            'clinic.manage' => $users->filter(fn (User $u) => $u->hasPermission('clinic.manage')),
            'cafeteria.manage' => $users->filter(fn (User $u) => $u->hasPermission('cafeteria.manage')),
            'library.manage' => $users->filter(fn (User $u) => $u->hasPermission('library.manage')),
        ];

        $dueImmunizations = Immunization::query()
            ->whereNotNull('next_due_date')
            ->whereDate('next_due_date', '<=', $soon)
            ->with(['student:id,full_name', 'employee:id,full_name'])
            ->get();
        $allImmunizations = $dueImmunizations->isEmpty()
            ? collect()
            : Immunization::query()->get(['id', 'student_id', 'employee_id', 'vaccine_name', 'dose_number']);

        foreach ($dueImmunizations as $record) {
            $followedUp = $allImmunizations->contains(fn (Immunization $other) => $other->id !== $record->id
                && $other->vaccine_name === $record->vaccine_name
                && $other->dose_number > $record->dose_number
                && ($record->student_id
                    ? $other->student_id === $record->student_id
                    : $other->employee_id === $record->employee_id));

            if ($followedUp) {
                continue;
            }

            $key = 'immunization:due:'.$record->id.':'.$record->next_due_date->toDateString();
            $count += $this->notifyManagers($managers['clinic.manage'], $record->school_id, $key, new ImmunizationDue($record, $key));
        }

        foreach (Medicine::query()->get() as $medicine) {
            if ($medicine->isLowStock()) {
                $key = 'medicine:low:'.$medicine->id.':'.$medicine->stock;
                $count += $this->notifyManagers($managers['clinic.manage'], $medicine->school_id, $key, new LowStockMedicine($medicine, $key));
            }

            if ($medicine->expiry_date && $medicine->expiry_date->between($today, $soon)) {
                $key = 'medicine:expiring:'.$medicine->id.':'.$medicine->expiry_date->toDateString();
                $count += $this->notifyManagers($managers['clinic.manage'], $medicine->school_id, $key, new ExpiringMedicine($medicine, $key));
            }
        }

        foreach (CafeteriaInventoryItem::query()->get() as $item) {
            if ($item->isLowStock()) {
                $key = 'cafeteria:low:'.$item->id.':'.$item->quantity;
                $count += $this->notifyManagers($managers['cafeteria.manage'], $item->school_id, $key, new LowStockInventory($item, $key));
            }

            if ($item->expiry_date && $item->expiry_date->between($today, $soon)) {
                $key = 'cafeteria:expiring:'.$item->id.':'.$item->expiry_date->toDateString();
                $count += $this->notifyManagers($managers['cafeteria.manage'], $item->school_id, $key, new ExpiringInventory($item, $key));
            }
        }

        BookLoan::query()
            ->where('status', 'borrowed')
            ->whereNotNull('due_at')
            ->whereDate('due_at', '<', $today)
            ->update(['status' => 'overdue', 'updated_at' => now()]);

        $overdueLoans = BookLoan::query()
            ->where('status', 'overdue')
            ->whereNotNull('due_at')
            ->whereDate('due_at', '<', $today)
            ->with(['book', 'member'])
            ->get();

        foreach ($overdueLoans as $loan) {
            $key = 'library:overdue:'.$loan->id;
            $count += $this->notifyManagers($managers['library.manage'], $loan->school_id, $key, new OverdueLibraryLoan($loan, $key));
        }

        $this->info($count.' alert(s) generated.');

        return self::SUCCESS;
    }

    private function notifyManagers(Collection $managers, ?string $schoolId, string $key, Notification $notification): int
    {
        $count = 0;

        foreach ($managers as $user) {
            if (! $user->hasGroupScope() && $user->school_id !== $schoolId) {
                continue;
            }

            if ($this->hasUnread($user, $key)) {
                continue;
            }

            $user->notify($notification);
            $count++;
        }

        return $count;
    }

    private function hasUnread(User $user, string $key): bool
    {
        return $user->unreadNotifications
            ->contains(fn ($notification) => ($notification->data['alert_key'] ?? null) === $key);
    }
}
