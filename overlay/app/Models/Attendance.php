<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Attendance extends Model
{
    protected $guarded = [];

    protected $casts = [
        'attendance_date' => 'date:Y-m-d',
        'check_in_at' => 'datetime',
        'check_out_at' => 'datetime',
        'first_punch_at' => 'datetime',
        'last_punch_at' => 'datetime',
        'punch_count' => 'integer',
        'break_minutes' => 'integer',
        'worked_minutes' => 'integer',
        'overtime_minutes' => 'integer',
        'is_late' => 'boolean',
        'late_minutes' => 'integer',
        'is_early_leave' => 'boolean',
        'early_leave_minutes' => 'integer',
        'is_half_day' => 'boolean',
        'is_incomplete_punch' => 'boolean',
        'is_manual_override' => 'boolean',
    ];

    public function shift()
    {
        return $this->belongsTo(AttendanceShift::class, 'shift_id');
    }
}
