<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class ReferralFacility extends Model
{
    use HasUuids, BelongsToSchool;

    protected $fillable = [
        'school_id', 'branch_id', 'name', 'facility_code', 'address',
        'phone', 'is_mou_partner', 'available_services',
    ];

    protected function casts(): array
    {
        return [
            'is_mou_partner' => 'boolean',
            'available_services' => 'array',
        ];
    }
}
