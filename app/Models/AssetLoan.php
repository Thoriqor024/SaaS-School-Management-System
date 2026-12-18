<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssetLoan extends Model
{
    use HasUuids, BelongsToSchool;

    protected $fillable = [
        'school_id', 'asset_id', 'employee_id', 'student_id', 'quantity',
        'borrowed_at', 'due_at', 'returned_at', 'status', 'condition_out',
        'condition_in', 'notes', 'recorded_by',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'borrowed_at' => 'date',
            'due_at' => 'date',
            'returned_at' => 'date',
        ];
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function borrowerName(): string
    {
        if ($this->employee) {
            return $this->employee->full_name;
        }
        if ($this->student) {
            return $this->student->full_name;
        }

        return '—';
    }

    public function isOverdue(): bool
    {
        return in_array($this->status, ['borrowed', 'overdue'], true)
            && $this->due_at !== null
            && $this->due_at->lt(\Illuminate\Support\Carbon::today());
    }
}