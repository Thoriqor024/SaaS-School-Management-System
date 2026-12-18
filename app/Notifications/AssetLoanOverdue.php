<?php

namespace App\Notifications;

use App\Models\AssetLoan;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

class AssetLoanOverdue extends Notification
{
    public function __construct(private AssetLoan $loan)
    {
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $loan = $this->loan->loadMissing(['asset', 'employee', 'student']);

        return [
            'title' => 'Pinjaman aset terlambat',
            'body' => ($loan->asset?->name ?? 'Aset').' · '.($loan->borrowerName()).' · jatuh tempo '.$loan->due_at?->toDateString(),
            'url' => '/assets/loans?status=overdue',
            'asset_loan_id' => $loan->id,
        ];
    }
}
