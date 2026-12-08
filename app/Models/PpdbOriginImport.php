<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class PpdbOriginImport extends Model
{
    use HasUuids, BelongsToSchool;

    protected $fillable = [
        'school_id', 'period_label', 'original_name', 'file_path', 'format',
        'total_rows', 'matched_rows', 'uploaded_by', 'parsed_at',
    ];

    protected function casts(): array
    {
        return [
            'total_rows' => 'integer',
            'matched_rows' => 'integer',
            'parsed_at' => 'datetime',
        ];
    }

    public function rows()
    {
        return $this->hasMany(PpdbOriginRow::class, 'import_id');
    }

    public function uploader()
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function matchRate(): float
    {
        return $this->total_rows > 0
            ? round(($this->matched_rows / $this->total_rows) * 100, 1)
            : 0.0;
    }
}
