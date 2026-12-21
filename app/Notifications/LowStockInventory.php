<?php

namespace App\Notifications;

use App\Models\CafeteriaInventoryItem;
use Illuminate\Notifications\Notification;

class LowStockInventory extends Notification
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
            'title' => 'Stok dapur rendah',
            'body' => $this->item->name.' · stok '.$this->item->quantity.' '.$this->item->unit.' (min. '.$this->item->min_quantity.')',
            'url' => '/cafeteria/inventory',
            'inventory_item_id' => $this->item->id,
            'alert_key' => $this->alertKey,
        ];
    }
}