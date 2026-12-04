<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SchoolHoliday extends Model
{
    protected $guarded = [];
    protected $casts = ['holiday_date' => 'date:Y-m-d'];

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
