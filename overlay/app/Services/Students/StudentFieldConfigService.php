<?php

namespace App\Services\Students;

use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\Student;
use App\Models\StudentFieldConfig;
use App\Models\StudentFieldConfigLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class StudentFieldConfigService
{
    /**
     * Master catalog of configurable student registration fields grouped by module.
     *
     * @var array<string, array{label: string, module: string, default_mandatory?: bool, locked_enabled?: bool}>
     */
    public const CATALOG = [
        // Module 1: Personal Information
        'name' => ['label' => 'Student Full Name', 'module' => 'Personal Information', 'default_mandatory' => true, 'locked_enabled' => true],
        'name_bn' => ['label' => 'Student Name in Bengali', 'module' => 'Personal Information'],
        'birth_certificate_no' => ['label' => 'Student Birth Certificate Number', 'module' => 'Personal Information'],
        'date_of_birth' => ['label' => 'Student Date of Birth', 'module' => 'Personal Information'],
        'gender' => ['label' => 'Student Gender', 'module' => 'Personal Information'],
        'religion' => ['label' => 'Religion (Islam / Hindu)', 'module' => 'Personal Information'],
        'blood_group' => ['label' => 'Blood Group', 'module' => 'Personal Information'],
        'blood_hospital_name' => ['label' => 'Blood Test Hospital / Diagnostic Center', 'module' => 'Personal Information'],
        'blood_test_date' => ['label' => 'Blood Test Date', 'module' => 'Personal Information'],

        // Module 2: Father's Information
        'father_name' => ['label' => "Father's Full Name", 'module' => "Father's Information"],
        'father_nid' => ['label' => "Father's NID Number", 'module' => "Father's Information"],
        'father_dob' => ['label' => "Father's Date of Birth", 'module' => "Father's Information"],
        'father_mobile' => ['label' => "Father's Mobile Number", 'module' => "Father's Information"],
        'father_occupation' => ['label' => "Father's Occupation", 'module' => "Father's Information"],
        'father_email' => ['label' => "Father's Email Address", 'module' => "Father's Information"],

        // Module 3: Mother's Information
        'mother_name' => ['label' => "Mother's Full Name", 'module' => "Mother's Information"],
        'mother_nid' => ['label' => "Mother's NID Number", 'module' => "Mother's Information"],
        'mother_dob' => ['label' => "Mother's Date of Birth", 'module' => "Mother's Information"],
        'mother_mobile' => ['label' => "Mother's Mobile Number", 'module' => "Mother's Information"],
        'mother_occupation' => ['label' => "Mother's Occupation", 'module' => "Mother's Information"],
        'mother_email' => ['label' => "Mother's Email Address", 'module' => "Mother's Information"],

        // Module 4: Dynamic Guardian Information
        'guardian_type' => ['label' => 'Guardian Type Selector (Father / Mother / Others)', 'module' => 'Guardian Information'],
        'guardian_phone' => ['label' => 'Primary Guardian Mobile Number', 'module' => 'Guardian Information'],
        'other_guardian_details' => ['label' => 'Other Guardian Full Details (when Guardian = Others)', 'module' => 'Guardian Information'],

        // Module 5: Document Attachments
        'doc_student_photo' => ['label' => 'Student Passport-Size Photograph', 'module' => 'Document Attachments'],
        'doc_birth_certificate' => ['label' => 'Student Birth Certificate Scan', 'module' => 'Document Attachments'],
        'doc_father_nid_front' => ['label' => "Father's NID (Front Side)", 'module' => 'Document Attachments'],
        'doc_father_nid_back' => ['label' => "Father's NID (Back Side)", 'module' => 'Document Attachments'],
        'doc_mother_nid_front' => ['label' => "Mother's NID (Front Side)", 'module' => 'Document Attachments'],
        'doc_mother_nid_back' => ['label' => "Mother's NID (Back Side)", 'module' => 'Document Attachments'],
        'doc_guardian_nid_front' => ['label' => "Other Guardian's NID (Front Side)", 'module' => 'Document Attachments'],
        'doc_guardian_nid_back' => ['label' => "Other Guardian's NID (Back Side)", 'module' => 'Document Attachments'],
        'doc_blood_group_report' => ['label' => 'Student Blood Group Test Report', 'module' => 'Document Attachments'],

        // Module 6: Academic Information
        'admission_no' => ['label' => 'Admission Number', 'module' => 'Academic Information'],
        'registration_no' => ['label' => 'Board / Registration Number', 'module' => 'Academic Information'],
        'section_id' => ['label' => 'Class & Section', 'module' => 'Academic Information', 'default_mandatory' => true, 'locked_enabled' => true],
        'roll_no' => ['label' => 'Class Roll Number', 'module' => 'Academic Information', 'default_mandatory' => true, 'locked_enabled' => true],
        'study_group_id' => ['label' => 'Study Group (Science / Humanities / Business)', 'module' => 'Academic Information'],
        'shift' => ['label' => 'Shift (Morning / Day)', 'module' => 'Academic Information'],
        'previous_school' => ['label' => 'Previous School Name', 'module' => 'Academic Information'],
        'previous_class' => ['label' => 'Previous Class', 'module' => 'Academic Information'],
        'admitted_on' => ['label' => 'Admission Date', 'module' => 'Academic Information'],
        'student_status' => ['label' => 'Student Status', 'module' => 'Academic Information'],

        // Module 7: Address Information
        'present_address' => ['label' => 'Present Address', 'module' => 'Address Information'],
        'permanent_address' => ['label' => 'Permanent Address', 'module' => 'Address Information'],

        // Module 8: Emergency Contact Information
        'emergency_contact_name' => ['label' => 'Emergency Contact Person Name', 'module' => 'Emergency Contact'],
        'emergency_contact_relation' => ['label' => 'Emergency Contact Relationship', 'module' => 'Emergency Contact'],
        'emergency_contact_mobile' => ['label' => 'Emergency Contact Mobile Number', 'module' => 'Emergency Contact'],
        'emergency_contact_alt_mobile' => ['label' => 'Alternative Emergency Mobile Number', 'module' => 'Emergency Contact'],
    ];

    /**
     * Returns resolved field configuration map for the given Academic Year.
     *
     * @return array<string, array{key: string, label: string, module: string, enabled: bool, mandatory: bool, editable: bool, locked_enabled: bool}>
     */
    public function forYear(?int $yearId): array
    {
        $saved = $yearId
            ? StudentFieldConfig::query()
                ->where('academic_year_id', $yearId)
                ->get()
                ->keyBy('field_key')
            : collect();

        $resolved = [];
        foreach (self::CATALOG as $key => $meta) {
            $locked = (bool) ($meta['locked_enabled'] ?? false);
            $defaultMandatory = (bool) ($meta['default_mandatory'] ?? false);
            /** @var ?StudentFieldConfig $row */
            $row = $saved->get($key);

            $enabled = $locked ? true : ($row ? (bool) $row->is_enabled : true);
            $mandatory = ! $enabled ? false : ($locked && $defaultMandatory ? true : ($row ? (bool) $row->is_mandatory : $defaultMandatory));
            $editable = $row ? (bool) $row->is_editable : true;

            $resolved[$key] = [
                'key' => $key,
                'label' => $meta['label'],
                'module' => $meta['module'],
                'enabled' => $enabled,
                'mandatory' => $mandatory,
                'editable' => $editable,
                'locked_enabled' => $locked,
            ];
        }

        return $resolved;
    }

    /**
     * Group field configs by module name for admin display.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public function groupedForYear(?int $yearId): array
    {
        $flat = $this->forYear($yearId);
        $grouped = [];
        foreach ($flat as $item) {
            $grouped[$item['module']][] = $item;
        }

        return $grouped;
    }

    /**
     * Save field configurations for a single Academic Year without affecting other years.
     *
     * @param  array<string, array{enabled?: mixed, mandatory?: mixed, editable?: mixed}>  $fieldsInput
     */
    public function saveForYear(int $yearId, array $fieldsInput, ?int $userId = null): void
    {
        DB::transaction(function () use ($yearId, $fieldsInput, $userId) {
            $before = $this->forYear($yearId);
            $snapshot = [];
            $changedCount = 0;

            foreach (self::CATALOG as $key => $meta) {
                $locked = (bool) ($meta['locked_enabled'] ?? false);
                $defaultMandatory = (bool) ($meta['default_mandatory'] ?? false);
                $in = $fieldsInput[$key] ?? [];

                $enabled = $locked ? true : ! empty($in['enabled']);
                $mandatory = ! $enabled ? false : ($locked && $defaultMandatory ? true : ! empty($in['mandatory']));
                $editable = ! empty($in['editable']);

                if (
                    $before[$key]['enabled'] !== $enabled ||
                    $before[$key]['mandatory'] !== $mandatory ||
                    $before[$key]['editable'] !== $editable
                ) {
                    $changedCount++;
                }

                StudentFieldConfig::updateOrCreate(
                    ['academic_year_id' => $yearId, 'field_key' => $key],
                    [
                        'is_enabled' => $enabled,
                        'is_mandatory' => $mandatory,
                        'is_editable' => $editable,
                        'updated_by' => $userId,
                    ]
                );

                $snapshot[$key] = ['enabled' => $enabled, 'mandatory' => $mandatory, 'editable' => $editable];
            }

            $yearName = AcademicYear::find($yearId)?->name ?? (string) $yearId;
            StudentFieldConfigLog::create([
                'academic_year_id' => $yearId,
                'action' => 'updated',
                'summary' => "Updated {$changedCount} field setting(s) for Academic Year {$yearName}",
                'snapshot' => $snapshot,
                'acted_by' => $userId,
                'created_at' => now(),
            ]);

            AuditLog::record('student_field_config.updated', AcademicYear::find($yearId), null, [
                'academic_year_id' => $yearId,
                'changed_fields' => $changedCount,
            ], $userId);
        });
    }

    /**
     * Copy all field configurations from one Academic Year to another.
     */
    public function copyYear(int $fromYearId, int $toYearId, ?int $userId = null): int
    {
        return DB::transaction(function () use ($fromYearId, $toYearId, $userId) {
            $source = $this->forYear($fromYearId);
            $snapshot = [];
            $count = 0;

            foreach ($source as $key => $cfg) {
                StudentFieldConfig::updateOrCreate(
                    ['academic_year_id' => $toYearId, 'field_key' => $key],
                    [
                        'is_enabled' => $cfg['enabled'],
                        'is_mandatory' => $cfg['mandatory'],
                        'is_editable' => $cfg['editable'],
                        'updated_by' => $userId,
                    ]
                );
                $snapshot[$key] = [
                    'enabled' => $cfg['enabled'],
                    'mandatory' => $cfg['mandatory'],
                    'editable' => $cfg['editable'],
                ];
                $count++;
            }

            $fromName = AcademicYear::find($fromYearId)?->name ?? (string) $fromYearId;
            $toName = AcademicYear::find($toYearId)?->name ?? (string) $toYearId;

            StudentFieldConfigLog::create([
                'academic_year_id' => $toYearId,
                'action' => 'copied',
                'summary' => "Copied {$count} field settings from Academic Year {$fromName} to {$toName}",
                'snapshot' => $snapshot,
                'acted_by' => $userId,
                'created_at' => now(),
            ]);

            AuditLog::record('student_field_config.copied', AcademicYear::find($toYearId), null, [
                'from_year_id' => $fromYearId,
                'to_year_id' => $toYearId,
                'copied_fields' => $count,
            ], $userId);

            return $count;
        });
    }

    /**
     * Build backend validation rules dynamically for the selected Academic Year.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function buildValidationRules(
        ?int $yearId,
        bool $isDraft,
        bool $isUpdate = false,
        ?Student $existing = null,
        array $input = []
    ): array {
        $cfg = $this->forYear($yearId);
        $guardianType = (string) ($input['guardian_type'] ?? $existing?->guardian_type ?? '');
        $sameAddress = ! empty($input['permanent_same_as_present']);
        $existingDocs = $existing ? $existing->documents()->pluck('doc_type')->all() : [];
        $removingDocs = is_array($input['remove_documents'] ?? null) ? $input['remove_documents'] : [];

        $req = function (string $key) use ($cfg, $isDraft): string {
            if ($isDraft) {
                return $key === 'name' ? 'required' : 'nullable';
            }
            if (empty($cfg[$key]['enabled'])) {
                return 'nullable';
            }

            return ! empty($cfg[$key]['mandatory']) ? 'required' : 'nullable';
        };

        $docReq = function (string $cfgKey, string $docType, bool $onlyOthers = false) use ($cfg, $isDraft, $guardianType, $existingDocs, $removingDocs): string {
            if ($isDraft || empty($cfg[$cfgKey]['enabled']) || empty($cfg[$cfgKey]['mandatory'])) {
                return 'nullable';
            }
            if ($onlyOthers && $guardianType !== 'others') {
                return 'nullable';
            }
            $alreadyHas = in_array($docType, $existingDocs, true) && ! in_array($docType, $removingDocs, true);

            return $alreadyHas ? 'nullable' : 'required';
        };

        $hasEnrollmentAlready = $isUpdate && $existing && $existing->enrollments()->exists();

        $rules = [
            'academic_year_id' => [$isUpdate && $hasEnrollmentAlready ? 'nullable' : 'required', 'exists:academic_years,id'],
            'section_id' => [$isDraft || ($isUpdate && $hasEnrollmentAlready) ? 'nullable' : 'required', 'exists:sections,id'],
            'roll_no' => [$isDraft || ($isUpdate && $hasEnrollmentAlready) ? 'nullable' : 'required', 'integer', 'min:1'],

            // Module 1: Personal
            'name' => ['required', 'string', 'max:150'],
            'name_bn' => [$req('name_bn'), 'string', 'max:150'],
            'birth_certificate_no' => [$req('birth_certificate_no'), 'string', 'max:60'],
            'date_of_birth' => [$req('date_of_birth'), 'date'],
            'gender' => [$req('gender'), Rule::in(['male', 'female'])],
            'religion' => [$req('religion'), Rule::in(Student::RELIGIONS)],
            'blood_group' => [$req('blood_group'), Rule::in(Student::BLOOD_GROUPS)],
            'blood_hospital_name' => [$req('blood_hospital_name'), 'string', 'max:150'],
            'blood_test_date' => [$req('blood_test_date'), 'date'],

            // Module 2: Father
            'father_name' => [$req('father_name'), 'string', 'max:150'],
            'father_nid' => [$req('father_nid'), 'string', 'max:40'],
            'father_dob' => [$req('father_dob'), 'date'],
            'father_mobile' => [$req('father_mobile'), 'string', 'max:25'],
            'father_occupation' => [$req('father_occupation'), 'string', 'max:100'],
            'father_email' => [$req('father_email'), 'email', 'max:150'],

            // Module 3: Mother
            'mother_name' => [$req('mother_name'), 'string', 'max:150'],
            'mother_nid' => [$req('mother_nid'), 'string', 'max:40'],
            'mother_dob' => [$req('mother_dob'), 'date'],
            'mother_mobile' => [$req('mother_mobile'), 'string', 'max:25'],
            'mother_occupation' => [$req('mother_occupation'), 'string', 'max:100'],
            'mother_email' => [$req('mother_email'), 'email', 'max:150'],

            // Module 4: Guardian
            'guardian_type' => [$req('guardian_type'), Rule::in(array_keys(Student::GUARDIAN_TYPES))],
            'guardian_phone' => [$req('guardian_phone'), 'string', 'max:25'],
            'guardian_name' => [
                (! $isDraft && $guardianType === 'others' && ! empty($cfg['other_guardian_details']['enabled']) && ! empty($cfg['other_guardian_details']['mandatory'])) ? 'required' : 'nullable',
                'string', 'max:150',
            ],
            'guardian_relation' => [
                (! $isDraft && $guardianType === 'others' && ! empty($cfg['other_guardian_details']['enabled']) && ! empty($cfg['other_guardian_details']['mandatory'])) ? 'required' : 'nullable',
                'string', 'max:40',
            ],
            'guardian_relation_custom' => [
                (! $isDraft && $guardianType === 'others' && ($input['guardian_relation'] ?? '') === 'Other') ? 'required' : 'nullable',
                'string', 'max:80',
            ],
            'guardian_nid' => ['nullable', 'string', 'max:40'],
            'guardian_dob' => ['nullable', 'date'],
            'guardian_occupation' => ['nullable', 'string', 'max:100'],
            'guardian_address' => ['nullable', 'string', 'max:255'],

            // Module 6: Academic
            'admission_no' => [
                $req('admission_no'), 'string', 'max:40',
                Rule::unique('students', 'admission_no')->ignore($existing?->id),
            ],
            'registration_no' => [
                $req('registration_no'), 'string', 'max:30',
                Rule::unique('students', 'registration_no')->ignore($existing?->id),
            ],
            'study_group_id' => [$req('study_group_id'), 'exists:study_groups,id'],
            'shift' => [$req('shift'), 'string', 'max:30'],
            'previous_school' => [$req('previous_school'), 'string', 'max:180'],
            'previous_class' => [$req('previous_class'), 'string', 'max:50'],
            'admitted_on' => [$req('admitted_on'), 'date'],
            'status' => [$req('student_status'), Rule::in(array_keys(Student::STATUSES))],

            // Module 7: Address
            'address' => ['nullable', 'string', 'max:255'],
            'present_address' => ['nullable', 'array'],
            'present_address.division' => ['nullable', 'string', 'max:80'],
            'present_address.district' => [
                (! $isDraft && ! empty($cfg['present_address']['enabled']) && ! empty($cfg['present_address']['mandatory']) && empty($input['address']) && empty($input['present_address']['full_address'])) ? 'required' : 'nullable',
                'string', 'max:80',
            ],
            'present_address.upazila' => ['nullable', 'string', 'max:80'],
            'present_address.post_office' => ['nullable', 'string', 'max:80'],
            'present_address.village' => ['nullable', 'string', 'max:120'],
            'present_address.postal_code' => ['nullable', 'string', 'max:20'],
            'present_address.full_address' => ['nullable', 'string', 'max:255'],
            'permanent_same_as_present' => ['nullable', 'boolean'],
            'permanent_address' => ['nullable', 'array'],
            'permanent_address.division' => ['nullable', 'string', 'max:80'],
            'permanent_address.district' => [
                (! $isDraft && ! $sameAddress && ! empty($cfg['permanent_address']['enabled']) && ! empty($cfg['permanent_address']['mandatory']) && empty($input['permanent_address']['full_address'])) ? 'required' : 'nullable',
                'string', 'max:80',
            ],
            'permanent_address.upazila' => ['nullable', 'string', 'max:80'],
            'permanent_address.post_office' => ['nullable', 'string', 'max:80'],
            'permanent_address.village' => ['nullable', 'string', 'max:120'],
            'permanent_address.postal_code' => ['nullable', 'string', 'max:20'],
            'permanent_address.full_address' => ['nullable', 'string', 'max:255'],

            // Module 8: Emergency Contact
            'emergency_contact_name' => [$req('emergency_contact_name'), 'string', 'max:150'],
            'emergency_contact_relation' => [$req('emergency_contact_relation'), 'string', 'max:60'],
            'emergency_contact_mobile' => [$req('emergency_contact_mobile'), 'string', 'max:25'],
            'emergency_contact_alt_mobile' => [$req('emergency_contact_alt_mobile'), 'string', 'max:25'],

            // Module 5: Documents (JPG/PNG for photo; JPG/PNG/PDF for documents, max 5MB = 5120 KB)
            'documents' => ['nullable', 'array'],
            'documents.student_photo' => [$docReq('doc_student_photo', 'student_photo'), 'file', 'mimes:jpg,jpeg,png', 'max:5120'],
            'documents.birth_certificate' => [$docReq('doc_birth_certificate', 'birth_certificate'), 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
            'documents.father_nid_front' => [$docReq('doc_father_nid_front', 'father_nid_front'), 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
            'documents.father_nid_back' => [$docReq('doc_father_nid_back', 'father_nid_back'), 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
            'documents.mother_nid_front' => [$docReq('doc_mother_nid_front', 'mother_nid_front'), 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
            'documents.mother_nid_back' => [$docReq('doc_mother_nid_back', 'mother_nid_back'), 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
            'documents.guardian_nid_front' => [$docReq('doc_guardian_nid_front', 'guardian_nid_front', true), 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
            'documents.guardian_nid_back' => [$docReq('doc_guardian_nid_back', 'guardian_nid_back', true), 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
            'documents.blood_group_report' => [$docReq('doc_blood_group_report', 'blood_group_report'), 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
            'remove_documents' => ['nullable', 'array'],
            'remove_documents.*' => ['string', 'max:40'],
        ];

        return $rules;
    }
}
