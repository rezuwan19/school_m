<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TeacherProfileUpdateRequest extends Model
{
    protected $guarded = [];

    public const STATUSES = [
        'pending' => 'Pending Approval (Headmaster / Principal / Super Admin)',
        'approved' => 'Approved & Live',
        'rejected' => 'Rejected',
    ];

    /** @var array<string, string> */
    public const FIELD_LABELS = [
        'name' => 'Full Name',
        'name_bn' => 'Name (Bengali)',
        'email' => 'Login Email',
        'phone' => 'Mobile Number',
        'designation' => 'Designation',
        'joined_on' => 'Joined On',
        'primary_subject_id' => 'Main / Specialist Subject ID',
        'specialist_note' => 'Specialist Note',
        'nid_no' => 'NID Card No.',
        'birth_certificate_no' => 'Birth Certificate No.',
        'date_of_birth' => 'Date of Birth',
        'gender' => 'Gender',
        'religion' => 'Religion',
        'blood_group' => 'Blood Group',
        'marital_status' => 'Marital Status',
        'qualification' => 'Highest Qualification',
        'father_name' => "Father's Name",
        'mother_name' => "Mother's Name",
        'present_address' => 'Present Address',
        'permanent_same_as_present' => 'Permanent Same as Present',
        'permanent_address' => 'Permanent Address',
        'emergency_contact_name' => 'Emergency Contact Name',
        'emergency_contact_relation' => 'Emergency Relation',
        'emergency_contact_mobile' => 'Emergency Mobile',
        'emergency_contact_alt_mobile' => 'Emergency Alt. Mobile',
    ];

    protected $casts = [
        'current_snapshot' => 'array',
        'proposed_data' => 'array',
        'proposed_documents' => 'array',
        'reviewed_at' => 'datetime',
    ];

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * Compute human-readable list of changed fields (Before vs Requested).
     *
     * @return array<string, array{label: string, old: string, new: string}>
     */
    public function changedFields(): array
    {
        $oldMap = $this->current_snapshot ?? [];
        $newMap = $this->proposed_data ?? [];
        $diffs = [];

        foreach (self::FIELD_LABELS as $key => $label) {
            if (! array_key_exists($key, $newMap)) {
                continue;
            }
            $oldVal = $this->stringifyField($oldMap[$key] ?? null);
            $newVal = $this->stringifyField($newMap[$key] ?? null);
            if ($oldVal !== $newVal) {
                $diffs[$key] = [
                    'label' => $label,
                    'old' => $oldVal !== '' ? $oldVal : '-',
                    'new' => $newVal !== '' ? $newVal : '-',
                ];
            }
        }

        return $diffs;
    }

    private function stringifyField(mixed $v): string
    {
        if ($v === null || $v === '') {
            return '';
        }
        if (is_bool($v)) {
            return $v ? 'Yes' : 'No';
        }
        if (is_array($v)) {
            $parts = array_filter(array_map(static fn ($x) => trim((string) $x), $v), static fn ($x) => $x !== '');

            return implode(', ', $parts);
        }

        return trim((string) $v);
    }
}
