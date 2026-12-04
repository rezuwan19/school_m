<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StudentFieldConfigLog extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'snapshot' => 'array',
        'created_at' => 'datetime',
    ];

    public function academicYear()
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function actor()
    {
        return $this->belongsTo(User::class, 'acted_by');
    }
}
