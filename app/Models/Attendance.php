<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class Attendance extends Model
{
    use HasUuids, BelongsToSchool;

    protected $fillable = [
        'user_id', 'employee_id', 'school_id', 'branch_id', 'work_date', 'status',
        'check_in_at', 'check_out_at', 'late_minutes', 'source', 'notes', 'ip_address',
    ];

    protected function casts(): array
    {
        return [
            'work_date' => 'date',
            'check_in_at' => 'datetime',
            'check_out_at' => 'datetime',
            'late_minutes' => 'integer',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function isComplete(): bool
    {
        return $this->check_in_at !== null && $this->check_out_at !== null;
    }

    /**
     * A check-out is only accepted within 24 hours of the check-in.
     */
    public function checkOutDeadline(): ?Carbon
    {
        return $this->check_in_at?->copy()->addHours(24);
    }

    /**
     * The owner may still fix the times within 24 hours of the record.
     */
    public function editDeadline(): ?Carbon
    {
        return ($this->check_in_at ?? $this->created_at)?->copy()->addHours(24);
    }
}
