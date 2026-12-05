<?php

namespace App\Models;

use App\Models\Concerns\HasPermanentUid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Student extends Model
{
    use HasPermanentUid, SoftDeletes;

    public const UID_PREFIX = 'S';

    public const RELIGIONS = ['Islam', 'Hindu'];

    public const BLOOD_GROUPS = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];

    public const GUARDIAN_TYPES = ['father' => 'Father', 'mother' => 'Mother', 'others' => 'Others'];

    public const OTHER_GUARDIAN_RELATIONS = ['Brother', 'Sister', 'Uncle', 'Aunt', 'Grandfather', 'Grandmother', 'Other'];

    public const STATUSES = [
        'active' => 'Active',
        'inactive' => 'Inactive',
        'transferred' => 'Transferred',
        'graduated' => 'Graduated',
        'left' => 'Left',
    ];

    public const REGISTRATION_STATUSES = [
        'draft' => 'Draft',
        'submitted' => 'Submitted',
        'under_review' => 'Under Review',
        'approved' => 'Approved',
        'rejected' => 'Rejected',
        'correction_required' => 'Correction Required',
    ];

    public const STUDENT_TYPES = [
        'new' => 'New Student',
        'old' => 'Old Student (Existing before software launch)',
    ];

    public const SESSION_FEE_STATUSES = [
        'applicable' => 'Applicable (New Admission)',
        'paid_before_live' => 'Already Paid (Pre-launch)',
        'exempt' => 'Not Applicable (Old Student)',
    ];

    protected $guarded = [];

    protected $casts = [
        'date_of_birth' => 'date:Y-m-d',
        'admitted_on' => 'date:Y-m-d',
        'left_on' => 'date:Y-m-d',
        'blood_test_date' => 'date:Y-m-d',
        'father_dob' => 'date:Y-m-d',
        'mother_dob' => 'date:Y-m-d',
        'guardian_dob' => 'date:Y-m-d',
        'father_nid' => 'encrypted',
        'mother_nid' => 'encrypted',
        'guardian_nid' => 'encrypted',
        'present_address' => 'array',
        'permanent_address' => 'array',
        'draft_academic' => 'array',
        'permanent_same_as_present' => 'boolean',
    ];

    public function enrollments()
    {
        return $this->hasMany(Enrollment::class);
    }

    public function documents()
    {
        return $this->hasMany(StudentDocument::class);
    }

    public function verifications()
    {
        return $this->hasMany(StudentVerification::class)->orderByDesc('id');
    }

    public function openingDueRequests()
    {
        return $this->hasMany(OpeningDueRequest::class)->orderByDesc('id');
    }

    public function admitCardOverrides()
    {
        return $this->hasMany(AdmitCardOverride::class)->orderByDesc('id');
    }

    public function isOldStudent(): bool
    {
        return ($this->student_type ?? 'new') === 'old';
    }

    public function photoDocument(): ?StudentDocument
    {
        if ($this->relationLoaded('documents')) {
            return $this->documents->firstWhere('doc_type', 'student_photo');
        }

        return $this->documents()->where('doc_type', 'student_photo')->first();
    }

    /** সর্বশেষ শিক্ষাবর্ষের এনরোলমেন্ট */
    public function currentEnrollment(): ?Enrollment
    {
        return $this->enrollments()
            ->with(['section.schoolClass', 'academicYear', 'studyGroup'])
            ->get()
            ->sortByDesc(fn ($e) => $e->academicYear->starts_on)
            ->first();
    }

    public function events()
    {
        return PersonEvent::query()->where('person_type', 'student')->where('person_id', $this->id)->orderBy('occurred_on')->orderBy('id');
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

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst((string) $this->status);
    }

    public function registrationStatusLabel(): string
    {
        return self::REGISTRATION_STATUSES[$this->registration_status ?? 'approved'] ?? ucfirst((string) $this->registration_status);
    }
}
