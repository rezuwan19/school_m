<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ClassRoutine extends Model
{
    protected $guarded = [];

    public const SLOT_TYPES = [
        'class' => 'Subject Period',
        'break' => 'Tiffin / Break',
        'assembly' => 'Morning Assembly',
        'co_curricular' => 'Co-Curricular / Lab',
    ];

    public function academicYear()
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function section()
    {
        return $this->belongsTo(Section::class);
    }

    public function subject()
    {
        return $this->belongsTo(Subject::class);
    }

    public function teacher()
    {
        return $this->belongsTo(Teacher::class);
    }

    public function displayTitle(): string
    {
        if ($this->custom_label) {
            return $this->custom_label;
        }
        if ($this->subject) {
            return $this->subject->name;
        }

        return self::SLOT_TYPES[$this->slot_type] ?? ucfirst($this->slot_type);
    }
}
