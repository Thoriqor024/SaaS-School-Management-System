<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Asset extends Model
{
    use HasUuids, BelongsToSchool;

    protected $fillable = [
        'school_id', 'branch_id', 'asset_category_id', 'asset_code', 'name', 'type',
        'quantity', 'unit', 'condition', 'status', 'location', 'assigned_to_employee_id',
        'purchase_date', 'purchase_price', 'useful_life_years', 'salvage_value',
        'warranty_until', 'last_checked_at', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'purchase_date' => 'date',
            'warranty_until' => 'date',
            'last_checked_at' => 'date',
            'purchase_price' => 'decimal:2',
            'useful_life_years' => 'integer',
            'salvage_value' => 'decimal:2',
        ];
    }

    public function category()
    {
        return $this->belongsTo(AssetCategory::class, 'asset_category_id');
    }

    public function assignedTo()
    {
        return $this->belongsTo(Employee::class, 'assigned_to_employee_id');
    }

    public function loans()
    {
        return $this->hasMany(AssetLoan::class);
    }

    public function maintenances()
    {
        return $this->hasMany(AssetMaintenance::class);
    }

    /**
     * Straight-line depreciation summary. Fields are null when the asset has
     * no purchase price, purchase date, or useful life.
     *
     * @return array<string, float|int|null>
     */
    public function depreciation(): array
    {
        $price = $this->purchase_price !== null ? (float) $this->purchase_price : null;
        $salvage = $this->salvage_value !== null ? (float) $this->salvage_value : 0.0;
        $life = (int) ($this->useful_life_years ?? 0);

        $summary = [
            'purchase_price' => $price,
            'salvage_value' => $this->salvage_value !== null ? $salvage : null,
            'useful_life_years' => $life > 0 ? $life : null,
            'age_months' => null,
            'monthly_depreciation' => null,
            'accumulated_depreciation' => null,
            'book_value' => $price,
        ];

        if ($price === null || ! $this->purchase_date || $life <= 0) {
            return $summary;
        }

        $start = $this->purchase_date->copy()->startOfDay();
        $ageMonths = $start->gt(now()) ? 0 : (int) floor($start->diffInMonths(now()->startOfDay()));
        $depreciable = max(0.0, $price - $salvage);
        $monthly = $depreciable / ($life * 12);
        $accumulated = min($depreciable, $monthly * $ageMonths);

        $summary['age_months'] = $ageMonths;
        $summary['monthly_depreciation'] = round($monthly, 2);
        $summary['accumulated_depreciation'] = round($accumulated, 2);
        $summary['book_value'] = round($price - $accumulated, 2);

        return $summary;
    }

    public function conditionLabel(): string
    {
        return match ($this->condition) {
            'good' => 'Good',
            'minor_damage' => 'Minor damage',
            'major_damage' => 'Major damage',
            'broken' => 'Broken',
            default => ucfirst($this->condition),
        };
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'in_use' => 'In use',
            'in_storage' => 'In storage',
            'maintenance' => 'Maintenance',
            'retired' => 'Retired',
            default => ucfirst($this->status),
        };
    }
}
