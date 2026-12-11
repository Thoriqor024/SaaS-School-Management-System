<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SystemSetting extends Model
{
    protected $fillable = [
        'system_name', 'academic_year', 'employee_types', 'logo_path', 'favicon_path',
        'seo_title', 'seo_description', 'seo_keywords',
    ];

    protected function casts(): array
    {
        return ['employee_types' => 'array'];
    }

    public static function current(): self
    {
        return self::firstOrCreate([], ['system_name' => 'SiswaHub']);
    }
}
