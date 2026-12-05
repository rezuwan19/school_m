<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ExamRoutine extends Model
{
    protected $guarded = [];

    protected $casts = [
        'exam_date' => 'date:Y-m-d',
    ];

    public function exam()
    {
        return $this->belongsTo(Exam::class);
    }

    public function schoolClass()
    {
        return $this->belongsTo(SchoolClass::class);
    }

    public function subject()
    {
        return $this->belongsTo(Subject::class);
    }

    public function displaySubject(): string
    {
        if ($this->custom_subject) {
            return $this->custom_subject;
        }

        return $this->subject?->name ?? 'Paper';
    }
}
