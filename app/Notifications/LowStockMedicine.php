<?php

namespace App\Notifications;

use App\Models\Medicine;
use Illuminate\Notifications\Notification;

class LowStockMedicine extends Notification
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
            'title' => 'Stok obat rendah',
            'body' => $this->medicine->name.' · stok '.$this->medicine->stock.' '.$this->medicine->unit.' (min. '.$this->medicine->min_stock.')',
            'url' => '/clinic/medicines',
            'medicine_id' => $this->medicine->id,
            'alert_key' => $this->alertKey,
        ];
    }
}