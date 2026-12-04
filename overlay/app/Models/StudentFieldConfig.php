<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StudentFieldConfig extends Model
{
    protected $guarded = [];

    protected $casts = [
        'is_enabled' => 'boolean',
        'is_mandatory' => 'boolean',
        'is_editable' => 'boolean',
    ];

    public function academicYear()
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
