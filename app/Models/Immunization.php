<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Immunization extends Model
{
    use HasUuids, BelongsToSchool;

    protected $fillable = [
        'school_id', 'branch_id', 'patient_type', 'student_id', 'employee_id',
        'vaccine_name', 'dose_number', 'administered_at', 'administered_by_employee_id',
        'lot_number', 'expiry_date', 'next_due_date', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'dose_number' => 'integer',
            'administered_at' => 'date',
            'expiry_date' => 'date',
            'next_due_date' => 'date',
        ];
    }

    public function student()
    {
        return $this->belongsTo(Student::class);
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function administeredBy()
    {
        return $this->belongsTo(Employee::class, 'administered_by_employee_id');
    }

    public function displayName(): string
    {
        return $this->student?->full_name ?? $this->employee?->full_name ?? 'Unknown patient';
    }
}