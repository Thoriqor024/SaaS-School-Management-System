<?php

namespace App\Notifications;

use App\Models\Medicine;
use Illuminate\Notifications\Notification;

class ExpiringMedicine extends Notification
{
    public function __construct(private Medicine $medicine, private string $alertKey)
    {
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'title' => 'Obat mendekati kedaluwarsa',
            'body' => $this->medicine->name.' · kedaluwarsa '.$this->medicine->expiry_date?->toDateString(),
            'url' => '/clinic/medicines',
            'medicine_id' => $this->medicine->id,
            'alert_key' => $this->alertKey,
        ];
    }
}