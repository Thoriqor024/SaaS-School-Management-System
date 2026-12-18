<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CafeteriaStockMovement extends Model
{
    use HasUuids, BelongsToSchool;

    public const TYPES = ['opening', 'in', 'out', 'opname'];

    public const REASONS = ['usage', 'damaged', 'expired', 'other'];

    protected $table = 'cafeteria_stock_movements';

    protected $fillable = [
        'school_id', 'branch_id', 'cafeteria_inventory_item_id', 'movement_date', 'type',
        'quantity_in', 'quantity_out', 'balance_after', 'variance', 'reason', 'reference', 'note', 'recorded_by',
    ];

    protected function casts(): array
    {
        return [
            'movement_date' => 'date',
            'quantity_in' => 'decimal:2',
            'quantity_out' => 'decimal:2',
            'balance_after' => 'decimal:2',
            'variance' => 'decimal:2',
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(CafeteriaInventoryItem::class, 'cafeteria_inventory_item_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
