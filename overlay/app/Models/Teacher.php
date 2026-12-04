<?php

namespace App\Models;

use App\Models\Concerns\HasPermanentUid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Teacher extends Model
{
    use HasPermanentUid, SoftDeletes;

    public const UID_PREFIX = 'T';

    protected $guarded = [];
    protected $casts = ['joined_on' => 'date:Y-m-d', 'left_on' => 'date:Y-m-d', 'is_active' => 'boolean', 'can_take_all_attendance' => 'boolean'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function sectionsHeaded()
    {
        return $this->hasMany(Section::class, 'class_teacher_id');
    }

    public function events()
    {
        return PersonEvent::query()->where('person_type', 'teacher')->where('person_id', $this->id)->orderBy('occurred_on')->orderBy('id');
    }
}
