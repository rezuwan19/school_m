<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AcademicYear extends Model
{
    protected $guarded = [];
    protected $casts = ['starts_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d', 'is_current' => 'boolean'];

    public static function current(): ?self
    {
        return static::query()->where('is_current', true)->first() ?? static::query()->orderByDesc('starts_on')->first();
    }
}
