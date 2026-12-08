<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AttendanceShift extends Model
{
    protected $guarded = [];

    protected $casts = [
        'late_after_minutes' => 'integer',
        'early_leave_threshold_minutes' => 'integer',
        'min_punches' => 'integer',
        'half_day_minutes' => 'integer',
        'is_overnight' => 'boolean',
        'is_default' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function teachers(): HasMany
    {
        return $this->hasMany(Teacher::class, 'attendance_shift_id');
    }
}
