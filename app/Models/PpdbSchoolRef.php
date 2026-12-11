<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A read-only cache of the schools Kemendikdasmen publishes for a region.
 *
 * The portal is asked once per regency, then the picker reads from here so the
 * map renders instantly and the flow keeps working when the portal is slow.
 */
class PpdbSchoolRef extends Model
{
    use HasUuids;

    protected $fillable = [
        'npsn', 'name', 'level', 'status', 'address', 'village', 'district', 'city',
        'kode_kecamatan', 'kode_kabupaten', 'latitude', 'longitude', 'synced_at', 'coordinates_synced_at',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'synced_at' => 'datetime',
            'coordinates_synced_at' => 'datetime',
        ];
    }

    public function hasCoordinates(): bool
    {
        return $this->latitude !== null && $this->longitude !== null;
    }
}
