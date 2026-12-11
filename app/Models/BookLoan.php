<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class BookLoan extends Model
{
    use HasUuids, BelongsToSchool;

    protected $fillable = [
        'school_id', 'book_id', 'library_member_id', 'borrowed_at', 'due_at',
        'returned_at', 'status', 'recorded_by', 'notes',
        'idempotency_key', 'condition_on_return', 'fine_amount', 'fine_paid_at',
        'renewals',
    ];

    protected function casts(): array
    {
        return [
            'borrowed_at' => 'date',
            'due_at' => 'date',
            'returned_at' => 'date',
            'fine_amount' => 'decimal:2',
            'fine_paid_at' => 'datetime',
            'renewals' => 'integer',
        ];
    }

    public function book()
    {
        return $this->belongsTo(Book::class);
    }

    public function member()
    {
        return $this->belongsTo(LibraryMember::class, 'library_member_id');
    }

    public function recorder()
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function renewalKeys()
    {
        return $this->hasMany(LoanRenewalKey::class);
    }

    public function isOverdue(): bool
    {
        return in_array($this->status, ['borrowed', 'overdue'], true) && $this->due_at?->isPast();
    }

    public function outstandingFine(): float
    {
        return $this->fine_paid_at === null ? (float) $this->fine_amount : 0.0;
    }
}
