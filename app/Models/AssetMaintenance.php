<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class AssetMaintenance extends Model
{
    use HasUuids, BelongsToSchool;

    protected $fillable = [
        'asset_id', 'school_id', 'type', 'performed_at', 'cost', 'vendor',
        'performed_by', 'notes', 'recorded_by',
    ];

    protected function casts(): array
    {
        return [
            'performed_at' => 'date',
            'cost' => 'decimal:2',
        ];
    }

    public function asset()
    {
        return $this->belongsTo(Asset::class);
    }

    public function recorder()
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
