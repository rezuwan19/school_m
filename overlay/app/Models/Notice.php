<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Notice extends Model
{
    protected $guarded = [];
    protected $casts = ['published_on' => 'date:Y-m-d'];

    public static function latestFirst(int $limit = 20)
    {
        return static::query()->orderByDesc('published_on')->orderByDesc('id')->limit($limit)->get();
    }
}
