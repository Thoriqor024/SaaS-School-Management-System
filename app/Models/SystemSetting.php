<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SystemSetting extends Model
{
    protected $fillable = [
        'system_name', 'academic_year', 'work_start_time', 'work_end_time', 'employee_types',
        'logo_path', 'favicon_path', 'seo_title', 'seo_description', 'seo_keywords',
    ];

    protected function casts(): array
    {
        return ['employee_types' => 'array'];
    }

    public static function current(): self
    {
        return self::firstOrCreate([], ['system_name' => 'SiswaHub']);
    }

    /**
     * Employee types from the settings, with the built-in list as fallback.
     */
    public static function employeeTypes(): array
    {
        return self::current()->employee_types ?: ['teacher', 'staff', 'general'];
    }
}
