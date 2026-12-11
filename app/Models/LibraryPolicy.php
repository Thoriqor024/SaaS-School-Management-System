<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;

class LibraryPolicy extends Model
{
    use HasUuids, BelongsToSchool;

    protected $fillable = [
        'school_id', 'loan_days', 'renewal_days', 'max_renewals', 'grace_days',
        'fine_per_day', 'fine_max',
    ];

    protected function casts(): array
    {
        return [
            'loan_days' => 'integer',
            'renewal_days' => 'integer',
            'max_renewals' => 'integer',
            'grace_days' => 'integer',
            'fine_per_day' => 'decimal:2',
            'fine_max' => 'decimal:2',
        ];
    }

    /**
     * Policy for a school, falling back to sensible defaults when none is saved.
     */
    public static function forSchool(?string $schoolId): self
    {
        if (! $schoolId) {
            return new self(self::defaults());
        }

        try {
            return self::firstOrCreate(['school_id' => $schoolId], self::defaults());
        } catch (QueryException) {
            // Two requests created the policy at the same moment; use the winner.
            return self::where('school_id', $schoolId)->firstOrFail();
        }
    }

    public static function defaults(): array
    {
        return [
            'loan_days' => 14,
            'renewal_days' => 7,
            'max_renewals' => 1,
            'grace_days' => 0,
            'fine_per_day' => 0,
            'fine_max' => null,
        ];
    }

    /**
     * Days past due, before the grace period is applied.
     */
    public function rawLateDays(?Carbon $dueAt, ?Carbon $asOf = null): int
    {
        if (! $dueAt) {
            return 0;
        }

        $today = ($asOf ?? Carbon::today())->copy()->startOfDay();
        $due = $dueAt->copy()->startOfDay();

        return $due->greaterThanOrEqualTo($today) ? 0 : (int) $due->diffInDays($today);
    }

    /**
     * Chargeable days after the grace period.
     */
    public function lateDays(?Carbon $dueAt, ?Carbon $asOf = null): int
    {
        return max(0, $this->rawLateDays($dueAt, $asOf) - $this->grace_days);
    }

    /**
     * Fine for a due date, capped by fine_max when set.
     */
    public function fineFor(?Carbon $dueAt, ?Carbon $asOf = null): float
    {
        $fine = $this->lateDays($dueAt, $asOf) * (float) $this->fine_per_day;

        if ($this->fine_max !== null) {
            $fine = min($fine, (float) $this->fine_max);
        }

        return round($fine, 2);
    }
}
