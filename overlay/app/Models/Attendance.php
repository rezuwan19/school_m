<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Attendance extends Model
{
    protected $guarded = [];
    protected $casts = ['attendance_date' => 'date:Y-m-d', 'check_in_at' => 'datetime', 'check_out_at' => 'datetime'];
}
