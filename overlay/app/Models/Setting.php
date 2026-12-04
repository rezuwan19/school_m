<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    protected $table = 'app_settings';
    protected $primaryKey = 'key';
    public $incrementing = false;
    protected $keyType = 'string';
    protected $guarded = [];

    public static function get(string $key, ?string $default = null): ?string
    {
        $v = static::query()->whereKey($key)->value('value');

        return $v ?? $default;
    }

    public static function put(string $key, ?string $value): void
    {
        $now = now();
        $exists = static::query()->whereKey($key)->exists();
        if ($exists) {
            static::query()->whereKey($key)->update(['value' => $value, 'updated_at' => $now]);
        } else {
            static::query()->insert(['key' => $key, 'value' => $value, 'created_at' => $now, 'updated_at' => $now]);
        }
    }
}
