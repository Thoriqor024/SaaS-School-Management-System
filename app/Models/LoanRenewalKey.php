<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class LoanRenewalKey extends Model
{
    use HasUuids;

    protected $fillable = ['book_loan_id', 'idempotency_key'];

    public function loan()
    {
        return $this->belongsTo(BookLoan::class, 'book_loan_id');
    }
}
