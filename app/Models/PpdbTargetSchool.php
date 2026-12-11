<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class PpdbTargetSchool extends Model
{
    use HasUuids, BelongsToSchool;

    /**
     * A visit only counts as a real visit when the officer checked in this close to the school.
     */
    public const VISIT_RADIUS_METERS = 250;

    protected $fillable = [
        'school_id', 'branch_id', 'name', 'npsn', 'level', 'status', 'district', 'city',
        'address', 'latitude', 'longitude', 'estimated_students', 'pic_user_id', 'aliases', 'notes', 'source',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'estimated_students' => 'integer',
            'aliases' => 'array',
        ];
    }

    public function pic()
    {
        return $this->belongsTo(User::class, 'pic_user_id');
    }

    public function visits()
    {
        return $this->hasMany(PpdbVisit::class, 'target_school_id');
    }

    public function originRows()
    {
        return $this->hasMany(PpdbOriginRow::class, 'target_school_id');
    }

    public function aliasList(): array
    {
        return array_values(array_filter((array) $this->aliases, fn ($alias) => is_string($alias) && trim($alias) !== ''));
    }

    public function hasCoordinates(): bool
    {
        return $this->latitude !== null && $this->longitude !== null;
    }
}
