<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class PpdbVisit extends Model
{
    use HasUuids, BelongsToSchool;

    public const OUTCOMES = ['visited', 'not_reached'];

    public const METHODS = ['brochure', 'presentation', 'exhibition'];

    protected $fillable = [
        'school_id', 'target_school_id', 'user_id', 'outcome', 'visit_date', 'method',
        'brochure_count', 'audience_count',
        'checkin_latitude', 'checkin_longitude', 'accuracy_meters', 'distance_meters', 'is_verified',
        'photo_path', 'notes', 'verified_by', 'verified_at',
    ];

    protected function casts(): array
    {
        return [
            'visit_date' => 'date',
            'checkin_latitude' => 'float',
            'checkin_longitude' => 'float',
            'accuracy_meters' => 'integer',
            'distance_meters' => 'integer',
            'brochure_count' => 'integer',
            'audience_count' => 'integer',
            'is_verified' => 'boolean',
            'verified_at' => 'datetime',
        ];
    }

    public function targetSchool()
    {
        return $this->belongsTo(PpdbTargetSchool::class, 'target_school_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function verifier()
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    /**
     * Great-circle distance in metres between two coordinates.
     */
    public static function distanceMeters(float $lat1, float $lng1, float $lat2, float $lng2): int
    {
        $earthRadius = 6371000.0;
        $latDelta = deg2rad($lat2 - $lat1);
        $lngDelta = deg2rad($lng2 - $lng1);

        $a = sin($latDelta / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($lngDelta / 2) ** 2;

        return (int) round($earthRadius * 2 * asin(min(1.0, sqrt($a))));
    }

    public function state(): string
    {
        if ($this->outcome === 'not_reached') {
            return 'not_reached';
        }

        return $this->is_verified ? 'verified' : 'out_of_range';
    }

    public function methodLabel(): string
    {
        return match ($this->method) {
            'brochure' => 'Brochure handout',
            'presentation' => 'Class presentation',
            'exhibition' => 'Exhibition stand',
            default => '—',
        };
    }
}
