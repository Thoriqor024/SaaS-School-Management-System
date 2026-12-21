<?php

namespace App\Notifications;

use App\Models\BookLoan;
use Illuminate\Notifications\Notification;

class OverdueLibraryLoan extends Notification
{
    public function __construct(private BookLoan $loan, private string $alertKey)
    {
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $loan = $this->loan->loadMissing(['book', 'member']);

        return [
            'title' => 'Pinjaman perpustakaan terlambat',
            'body' => ($loan->book?->title ?? 'Buku').' · '.($loan->member?->full_name ?? 'Anggota').' · jatuh tempo '.$loan->due_at?->toDateString(),
            'url' => '/library/loans',
            'loan_id' => $loan->id,
            'alert_key' => $this->alertKey,
        ];
    }
}