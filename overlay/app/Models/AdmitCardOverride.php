<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AdmitCardOverride extends Model
{
    protected $guarded = [];

    protected $casts = [
        'due_snapshot' => 'decimal:2',
        'reviewed_at' => 'datetime',
    ];

    public function student()
    {
        return $this->belongsTo(Student::class);
    }

    public function exam()
    {
        return $this->belongsTo(Exam::class);
    }

    public function requester()
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
