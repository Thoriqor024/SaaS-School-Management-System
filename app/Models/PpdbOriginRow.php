<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class PpdbOriginRow extends Model
{
    use HasUuids;

    protected $fillable = [
        'import_id', 'raw_name', 'normalized_name', 'target_school_id',
        'applicant_count', 'match_type', 'confidence', 'page',
    ];

    protected function casts(): array
    {
        return [
            'applicant_count' => 'integer',
            'confidence' => 'float',
            'page' => 'integer',
        ];
    }

    public function import()
    {
        return $this->belongsTo(PpdbOriginImport::class, 'import_id');
    }

    public function targetSchool()
    {
        return $this->belongsTo(PpdbTargetSchool::class, 'target_school_id');
    }
}
