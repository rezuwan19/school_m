<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PersonEvent extends Model
{
    protected $guarded = [];
    protected $casts = ['details' => 'array', 'occurred_on' => 'date:Y-m-d'];

    public static function record(string $type, int $id, string $event, ?string $on = null, array $details = [], ?int $by = null): self
    {
        return static::create([
            'person_type' => $type, 'person_id' => $id, 'event' => $event,
            'occurred_on' => $on ?? today()->toDateString(), 'details' => $details ?: null, 'recorded_by' => $by,
        ]);
    }
}
