<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StaffReportAttachment extends Model
{
    use HasUuids;

    protected $fillable = [
        'staff_report_id',
        'path',
        'original_name',
        'mime',
        'size',
    ];

    public function report(): BelongsTo
    {
        return $this->belongsTo(StaffReport::class, 'staff_report_id');
    }
}
