<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Icd10Code extends Model
{
    use HasUuids;

    protected $fillable = ['code', 'name_id', 'name_en'];
}
