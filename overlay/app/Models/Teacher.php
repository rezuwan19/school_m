<?php

namespace App\Models;

use App\Models\Concerns\HasPermanentUid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Teacher extends Model
{
    use HasPermanentUid, SoftDeletes;

    public const UID_PREFIX = 'T';

    /** Dedicated kiosk/scanner or non-staff roles exempt from daily attendance tracking. */
    public const ATTENDANCE_EXEMPT_ROLES = ['attendance_scanner', 'super_admin', 'principal'];

    protected $guarded = [];

    protected $casts = [
        'joined_on' => 'date:Y-m-d',
        'left_on' => 'date:Y-m-d',
        'date_of_birth' => 'date:Y-m-d',
        'nid_no' => 'encrypted',
        'present_address' => 'array',
        'permanent_address' => 'array',
        'permanent_same_as_present' => 'boolean',
        'is_active' => 'boolean',
        'can_take_all_attendance' => 'boolean',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function primarySubject()
    {
        return $this->belongsTo(Subject::class, 'primary_subject_id');
    }

    public function isTeachingStaff(): bool
    {
        if ($this->relationLoaded('user') && $this->user) {
            if ($this->user->hasAnyRole(['head_teacher', 'teacher'])) {
                return true;
            }
            if ($this->user->roles->isNotEmpty()) {
                return false;
            }
        }

        return ($this->staff_category ?? 'teacher') === 'teacher';
    }

    public function primaryRoleName(): string
    {
        $role = $this->user?->roles?->first()?->name;

        return $role ?: (($this->staff_category ?? 'teacher') === 'teacher' ? 'teacher' : 'peon');
    }

    public function specialistLabel(): ?string
    {
        if ($this->primarySubject) {
            return $this->specialist_note
                ? "{$this->primarySubject->name} ({$this->specialist_note})"
                : $this->primarySubject->name;
        }

        return $this->specialist_note ?: null;
    }

    public function sectionsHeaded()
    {
        return $this->hasMany(Section::class, 'class_teacher_id');
    }

    public function documents()
    {
        return $this->hasMany(TeacherDocument::class);
    }

    public function profileUpdateRequests()
    {
        return $this->hasMany(TeacherProfileUpdateRequest::class);
    }

    public function attendanceShift()
    {
        return $this->belongsTo(AttendanceShift::class, 'attendance_shift_id');
    }

    public function biometricMappings()
    {
        return $this->hasMany(BiometricUserMapping::class);
    }

    public function leaves()
    {
        return $this->hasMany(TeacherLeave::class);
    }

    public function scopeAttendanceTracked($query)
    {
        return $query->whereDoesntHave('user.roles', fn ($rq) => $rq->whereIn('name', self::ATTENDANCE_EXEMPT_ROLES));
    }

    public function isAttendanceExempt(): bool
    {
        return (bool) $this->user?->hasAnyRole(self::ATTENDANCE_EXEMPT_ROLES);
    }

    public function photoDocument(): ?TeacherDocument
    {
        if ($this->relationLoaded('documents')) {
            return $this->documents->firstWhere('doc_type', 'teacher_photo');
        }

        return $this->documents()->where('doc_type', 'teacher_photo')->first();
    }

    public function formatAddress(?array $addr): string
    {
        if (! $addr) {
            return '';
        }

        $parts = array_filter([
            $addr['full_address'] ?? null,
            $addr['village'] ?? null,
            ! empty($addr['post_office']) ? 'PO: ' . $addr['post_office'] . (! empty($addr['postal_code']) ? ' (' . $addr['postal_code'] . ')' : '') : ($addr['postal_code'] ?? null),
            $addr['upazila'] ?? null,
            $addr['district'] ?? null,
            $addr['division'] ?? null,
        ]);

        return implode(', ', $parts);
    }

    public function events()
    {
        return PersonEvent::query()->where('person_type', 'teacher')->where('person_id', $this->id)->orderBy('occurred_on')->orderBy('id');
    }
}
