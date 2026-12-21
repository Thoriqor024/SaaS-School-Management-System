<?php

namespace App\Notifications;

use App\Models\CafeteriaInventoryItem;
use Illuminate\Notifications\Notification;

class ExpiringInventory extends Notification
{
    public function __construct(private CafeteriaInventoryItem $item, private string $alertKey)
    {
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'title' => 'Bahan dapur mendekati kedaluwarsa',
            'body' => $this->item->name.' · kedaluwarsa '.$this->item->expiry_date?->toDateString(),
            'url' => '/cafeteria/inventory',
            'inventory_item_id' => $this->item->id,
            'alert_key' => $this->alertKey,
        ];
    }
}