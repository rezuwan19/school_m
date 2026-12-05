<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\OpeningDueRequest;
use App\Models\PersonEvent;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentVerification;
use App\Models\StudyGroup;
use App\Services\Domain\EnrollmentService;
use App\Services\Domain\PersonRegistry;
use App\Services\Domain\ScanProfile;
use App\Services\Fees\FeeReports;
use App\Services\Fees\FeeService;
use App\Services\Identity\UidGenerator;
use App\Services\Students\StudentDocumentService;
use App\Services\Students\StudentFieldConfigService;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StudentController extends Controller
{
    public function index(Request $r, StudentDocumentService $docSvc)
    {
        $filters = [
            'q' => trim((string) $r->query('q', '')),
            'year_id' => $r->query('year_id') ? (int) $r->query('year_id') : null,
            'class_id' => $r->query('class_id') ? (int) $r->query('class_id') : null,
            'section_id' => $r->query('section_id') ? (int) $r->query('section_id') : null,
            'religion' => trim((string) $r->query('religion', '')),
            'blood_group' => trim((string) $r->query('blood_group', '')),
            'status' => trim((string) $r->query('status', '')),
            'registration_status' => trim((string) $r->query('registration_status', '')),
        ];

        $query = Student::query()
            ->with(['enrollments.section.schoolClass', 'enrollments.academicYear', 'enrollments.studyGroup', 'documents'])
            ->when($filters['q'] !== '', function ($w) use ($filters) {
                $q = $filters['q'];
                $uid = UidGenerator::normalize($q);
                $w->where(fn ($x) => $x
                    ->where('name', 'like', "%{$q}%")
                    ->orWhere('name_bn', 'like', "%{$q}%")
                    ->orWhere('uid', $uid)
                    ->orWhere('admission_no', 'like', "%{$q}%")
                    ->orWhere('registration_no', 'like', "%{$q}%")
                    ->orWhere('birth_certificate_no', 'like', "%{$q}%")
                    ->orWhere('guardian_phone', 'like', "%{$q}%")
                    ->orWhere('father_mobile', 'like', "%{$q}%")
                    ->orWhere('mother_mobile', 'like', "%{$q}%"));
            })
            ->when($filters['year_id'], function ($w) use ($filters) {
                $w->where(fn ($sub) => $sub
                    ->whereHas('enrollments', fn ($e) => $e->where('academic_year_id', $filters['year_id']))
                    ->orWhere('draft_academic->academic_year_id', $filters['year_id']));
            })
            ->when($filters['class_id'], function ($w) use ($filters) {
                $w->whereHas('enrollments.section', fn ($s) => $s->where('school_class_id', $filters['class_id']));
            })
            ->when($filters['section_id'], function ($w) use ($filters) {
                $w->whereHas('enrollments', fn ($e) => $e->where('section_id', $filters['section_id']));
            })
            ->when(in_array($filters['religion'], Student::RELIGIONS, true), fn ($w) => $w->where('religion', $filters['religion']))
            ->when(in_array($filters['blood_group'], Student::BLOOD_GROUPS, true), fn ($w) => $w->where('blood_group', $filters['blood_group']))
            ->when(array_key_exists($filters['status'], Student::STATUSES), fn ($w) => $w->where('status', $filters['status']))
            ->when(array_key_exists($filters['registration_status'], Student::REGISTRATION_STATUSES), fn ($w) => $w->where('registration_status', $filters['registration_status']))
            ->orderByDesc('id');

        $export = strtolower((string) $r->query('export', ''));
        if ($export === 'csv') {
            $canSensitive = $docSvc->canViewSensitive($r->user());
            $rows = [];
            foreach ($query->get() as $s) {
                $e = $s->currentEnrollment();
                $rows[] = [
                    $s->uid,
                    $canSensitive ? ($s->admission_no ?? '') : '',
                    $s->name,
                    $s->name_bn ?? '',
                    $e?->academicYear?->name ?? '',
                    $e?->section?->schoolClass?->name ?? '',
                    $e?->section?->name ?? '',
                    $e?->roll_no ?? '',
                    $e?->studyGroup?->name ?? '',
                    $e?->shift ?? '',
                    $canSensitive ? ($s->gender ?? '') : 'Restricted',
                    $canSensitive ? ($s->religion ?? '') : 'Restricted',
                    $canSensitive ? ($s->blood_group ?? '') : 'Restricted',
                    $canSensitive ? ($s->date_of_birth?->toDateString() ?? '') : 'Restricted',
                    $canSensitive ? ($s->birth_certificate_no ?? '') : 'Restricted',
                    $canSensitive ? ($s->father_name ?? '') : 'Restricted',
                    $canSensitive ? ($s->mother_name ?? '') : 'Restricted',
                    $canSensitive ? ($s->guardian_name ?: ($s->father_name ?? '')) : 'Restricted',
                    $canSensitive ? ($s->guardian_phone ?? '') : 'Restricted',
                    $canSensitive ? ($s->formatAddress($s->present_address) ?: ($s->address ?? '')) : 'Restricted',
                    $s->statusLabel(),
                    $canSensitive ? $s->registrationStatusLabel() : '',
                ];
            }

            $csv = FeeReports::csv([
                'Student ID', 'Admission No', 'Full Name', 'Name (BN)', 'Academic Year', 'Class', 'Section', 'Roll',
                'Group', 'Shift', 'Gender', 'Religion', 'Blood Group', 'Date of Birth', 'Birth Certificate No',
                'Father Name', 'Mother Name', 'Guardian Name', 'Guardian Phone', 'Present Address',
                'Student Status', 'Verification Status',
            ], $rows);

            return response($csv, 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="students-' . today()->toDateString() . '.csv"',
            ]);
        }

        if ($export === 'print') {
            return view('students.print', [
                'students' => $query->get(),
                'filters' => $filters,
                'canSensitive' => $docSvc->canViewSensitive($r->user()),
            ]);
        }

        $students = $query->simplePaginate(30)->withQueryString();
        $form = $this->formData();

        return view('students.index', [
            'students' => $students,
            'q' => $filters['q'],
            'filters' => $filters,
            'years' => $form['years'],
            'classes' => $form['classes'],
            'sections' => $form['sections'],
            'canConfigureFields' => $r->user()?->hasAnyRole(['super_admin', 'principal']) || $r->user()?->can('management.settings'),
        ]);
    }

    public function create(Request $r, StudentFieldConfigService $fieldSvc)
    {
        $data = $this->formData();
        $selectedYearId = (int) ($r->old('academic_year_id') ?: $r->query('year_id') ?: ($data['currentYear']?->id ?? $data['years']->first()?->id ?? 0));
        $selectedYear = $data['years']->firstWhere('id', $selectedYearId) ?? $data['currentYear'] ?? $data['years']->first();

        return view('students.create', $data + [
            'student' => null,
            'selectedYear' => $selectedYear,
            'fieldConfig' => $fieldSvc->forYear($selectedYear?->id),
            'previewMode' => $r->boolean('preview'),
            'docTypes' => StudentDocumentService::DOC_TYPES,
            'existingDocs' => collect(),
        ]);
    }

    public function store(
        Request $r,
        PersonRegistry $reg,
        FeeService $fees,
        StudentFieldConfigService $fieldSvc,
        StudentDocumentService $docSvc
    ) {
        if ($r->boolean('preview_mode')) {
            return back()->withInput()->with('status', 'Preview mode active — validation simulated and no student record was saved.');
        }

        $isDraft = $r->boolean('save_draft');
        $yearId = $r->input('academic_year_id') ? (int) $r->input('academic_year_id') : AcademicYear::current()?->id;

        $rules = $fieldSvc->buildValidationRules($yearId, $isDraft, false, null, $r->all());
        $v = $r->validate($rules);

        $cfg = $fieldSvc->forYear($yearId);
        $attrs = $this->prepareStudentAttributes($r, $v, $cfg, false, null);

        if ($isDraft) {
            $s = DB::transaction(function () use ($r, $v, $attrs, $yearId, $cfg, $docSvc) {
                $draftAcademic = [
                    'academic_year_id' => $yearId,
                    'section_id' => ! empty($v['section_id']) ? (int) $v['section_id'] : null,
                    'roll_no' => ! empty($v['roll_no']) ? (int) $v['roll_no'] : null,
                    'study_group_id' => ! empty($v['study_group_id']) ? (int) $v['study_group_id'] : null,
                    'shift' => $v['shift'] ?? null,
                ];

                $student = Student::create(array_merge($attrs, [
                    'admitted_on' => $attrs['admitted_on'] ?? today()->toDateString(),
                    'status' => 'inactive',
                    'registration_status' => 'draft',
                    'draft_academic' => $draftAcademic,
                ]));

                PersonEvent::record('student', $student->id, 'draft_saved', today()->toDateString(), ['uid' => $student->uid], $r->user()->id);

                StudentVerification::create([
                    'student_id' => $student->id,
                    'target_type' => 'registration',
                    'action' => 'draft',
                    'from_status' => null,
                    'to_status' => 'draft',
                    'remarks' => 'Saved as registration draft',
                    'acted_by' => $r->user()->id,
                    'created_at' => now(),
                ]);

                $this->syncUploadedDocuments($r, $student, $cfg, $docSvc);

                AuditLog::record('student.draft_created', $student, null, ['uid' => $student->uid], $r->user()->id);

                return $student->fresh();
            });

            return redirect()
                ->route('students.show', $s->uid)
                ->with('status', "Registration draft saved. Permanent ID: {$s->uid}. You can review and complete submission anytime.");
        }

        $chosenStatus = $attrs['status'] ?? 'active';
        $attrs['status'] = $chosenStatus;
        $attrs['registration_status'] = 'submitted';
        $attrs['draft_academic'] = null;

        try {
            $s = DB::transaction(function () use ($r, $reg, $v, $attrs, $cfg, $docSvc) {
                $student = $reg->admitStudent(
                    $attrs,
                    [
                        'academic_year_id' => (int) $v['academic_year_id'],
                        'section_id' => (int) $v['section_id'],
                        'roll_no' => (int) $v['roll_no'],
                        'study_group_id' => $v['study_group_id'] ?? null,
                        'shift' => (! empty($cfg['shift']['enabled'])) ? ($v['shift'] ?? null) : null,
                    ],
                    $r->user()->id
                );

                StudentVerification::create([
                    'student_id' => $student->id,
                    'target_type' => 'registration',
                    'action' => 'submitted',
                    'from_status' => null,
                    'to_status' => 'submitted',
                    'remarks' => 'Initial student registration submitted',
                    'acted_by' => $r->user()->id,
                    'created_at' => now(),
                ]);

                $this->syncUploadedDocuments($r, $student, $cfg, $docSvc);

                AuditLog::record('student.registered', $student, null, [
                    'uid' => $student->uid,
                    'religion' => $student->religion,
                    'guardian_type' => $student->guardian_type,
                ], $r->user()->id);

                return $student->fresh();
            });
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['roll_no' => $e->getMessage()]);
        }

        $msg = "Student added. Permanent ID: {$s->uid}";
        $openingDue = $this->submitOpeningDueIfAny($r, $s, $v);
        if ($openingDue) {
            $msg .= '. Opening due submitted to Accountant for verification.';
        }
        if ($s->isOldStudent()) {
            $msg .= ' (Old student: session/admission fee not charged).';
        } elseif ($r->boolean('charge_fees') && $s->status === 'active' && $r->user()->can('fees.invoice')) {
            try {
                $made = $fees->chargeOnAdmission($s->currentEnrollment(), $r->user()->id);
                $msg .= $made ? '. Invoices created: ' . collect($made)->map(fn ($i) => $i->title . ' ৳' . number_format($i->amount, 2))->implode(', ') : '. No admission/session fee is set for this class (see Fees → Fee structure).';
            } catch (DomainException $e) {
                $msg .= '. Fee invoices were NOT created: ' . $e->getMessage();
            }
        }

        return redirect()->route('students.show', $s->uid)->with('status', $msg);
    }

    public function edit(Request $r, Student $student, StudentFieldConfigService $fieldSvc)
    {
        $data = $this->formData();
        $cur = $student->currentEnrollment();
        $draftAcad = $student->draft_academic ?? [];
        $selectedYearId = (int) ($r->old('academic_year_id')
            ?: $r->query('year_id')
            ?: ($cur?->academic_year_id ?? ($draftAcad['academic_year_id'] ?? $data['currentYear']?->id ?? $data['years']->first()?->id ?? 0)));
        $selectedYear = $data['years']->firstWhere('id', $selectedYearId) ?? $data['currentYear'] ?? $data['years']->first();

        return view('students.edit', $data + [
            'student' => $student,
            'currentEnrollment' => $cur,
            'selectedYear' => $selectedYear,
            'fieldConfig' => $fieldSvc->forYear($selectedYear?->id),
            'previewMode' => false,
            'docTypes' => StudentDocumentService::DOC_TYPES,
            'existingDocs' => $student->documents()->get()->keyBy('doc_type'),
        ]);
    }

    public function update(
        Request $r,
        Student $student,
        EnrollmentService $enrSvc,
        FeeService $fees,
        StudentFieldConfigService $fieldSvc,
        StudentDocumentService $docSvc
    ) {
        $wasDraft = $student->registration_status === 'draft';
        $isDraft = $wasDraft && $r->boolean('save_draft');
        $cur = $student->currentEnrollment();
        $yearId = (int) ($r->input('academic_year_id') ?: ($cur?->academic_year_id ?? ($student->draft_academic['academic_year_id'] ?? AcademicYear::current()?->id ?? 0)));

        $rules = $fieldSvc->buildValidationRules($yearId, $isDraft, true, $student, $r->all());
        $v = $r->validate($rules);

        $cfg = $fieldSvc->forYear($yearId);
        $attrs = $this->prepareStudentAttributes($r, $v, $cfg, ! $wasDraft, $student);

        try {
            DB::transaction(function () use ($r, $student, $wasDraft, $isDraft, $cur, $yearId, $v, $attrs, $cfg, $enrSvc, $docSvc) {
                if ($isDraft) {
                    $attrs['status'] = 'inactive';
                    $attrs['registration_status'] = 'draft';
                    $attrs['draft_academic'] = [
                        'academic_year_id' => $yearId,
                        'section_id' => ! empty($v['section_id']) ? (int) $v['section_id'] : ($student->draft_academic['section_id'] ?? null),
                        'roll_no' => ! empty($v['roll_no']) ? (int) $v['roll_no'] : ($student->draft_academic['roll_no'] ?? null),
                        'study_group_id' => ! empty($v['study_group_id']) ? (int) $v['study_group_id'] : ($student->draft_academic['study_group_id'] ?? null),
                        'shift' => $v['shift'] ?? ($student->draft_academic['shift'] ?? null),
                    ];
                } elseif ($wasDraft) {
                    $attrs['status'] = $attrs['status'] ?? 'active';
                    $attrs['registration_status'] = 'submitted';
                    $attrs['draft_academic'] = null;
                } else {
                    if ($student->registration_status === 'correction_required') {
                        $attrs['registration_status'] = 'submitted';
                    }
                }

                $student->update($attrs);

                if (! $isDraft) {
                    if (! $cur && ! empty($v['section_id']) && ! empty($v['roll_no'])) {
                        $enrSvc->enroll(
                            $student,
                            $yearId,
                            (int) $v['section_id'],
                            (int) $v['roll_no'],
                            $v['study_group_id'] ?? null,
                            'regular',
                            $r->user()->id,
                            (! empty($cfg['shift']['enabled'])) ? ($v['shift'] ?? null) : null
                        );
                    } elseif ($cur) {
                        $newSec = ! empty($v['section_id']) ? (int) $v['section_id'] : (int) $cur->section_id;
                        $newRoll = ! empty($v['roll_no']) ? (int) $v['roll_no'] : (int) $cur->roll_no;
                        if (($newSec !== (int) $cur->section_id || $newRoll !== (int) $cur->roll_no)
                            && (! empty($cfg['section_id']['editable']) || ! empty($cfg['roll_no']['editable']))) {
                            $enrSvc->reassign($cur, $newSec, $newRoll, $r->user()->id);
                        }
                        $enrUpdates = [];
                        if (array_key_exists('study_group_id', $v) && ! empty($cfg['study_group_id']['editable'])) {
                            $enrUpdates['study_group_id'] = $v['study_group_id'] ?: null;
                        }
                        if (array_key_exists('shift', $v) && ! empty($cfg['shift']['editable'])) {
                            $enrUpdates['shift'] = $v['shift'] ?: null;
                        }
                        if ($enrUpdates) {
                            $cur->update($enrUpdates);
                        }
                    }

                    if ($wasDraft) {
                        StudentVerification::create([
                            'student_id' => $student->id,
                            'target_type' => 'registration',
                            'action' => 'submitted',
                            'from_status' => 'draft',
                            'to_status' => 'submitted',
                            'remarks' => 'Draft completed and submitted for verification',
                            'acted_by' => $r->user()->id,
                            'created_at' => now(),
                        ]);
                    }
                }

                if (! empty($v['remove_documents']) && is_array($v['remove_documents'])) {
                    foreach ($v['remove_documents'] as $docType) {
                        $existingDoc = $student->documents()->where('doc_type', $docType)->first();
                        if ($existingDoc) {
                            $docSvc->removeDocument($existingDoc, $r->user()->id);
                        }
                    }
                }

                $this->syncUploadedDocuments($r, $student, $cfg, $docSvc);

                AuditLog::record('student.updated', $student, null, [
                    'uid' => $student->uid,
                    'registration_status' => $student->registration_status,
                ], $r->user()->id);
            });
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['roll_no' => $e->getMessage()]);
        }

        $student->refresh();
        $msg = $isDraft
            ? 'Draft updated.'
            : ($wasDraft ? "Registration submitted for {$student->uid}." : 'Student information updated.');

        if (! $isDraft) {
            $openingDue = $this->submitOpeningDueIfAny($r, $student, $v);
            if ($openingDue) {
                $msg .= ' Opening due submitted to Accountant for verification.';
            }
        }

        if ($wasDraft && ! $isDraft && ! $student->isOldStudent() && $r->boolean('charge_fees') && $student->status === 'active' && $r->user()->can('fees.invoice') && $student->currentEnrollment()) {
            try {
                $fees->chargeOnAdmission($student->currentEnrollment(), $r->user()->id);
            } catch (DomainException) {
            }
        }

        return redirect()->route('students.show', $student->uid)->with('status', $msg);
    }

    public function show(Request $r, Student $student, ScanProfile $profile, StudentDocumentService $docSvc)
    {
        $u = $r->user();
        $p = $profile->forStudent($student, $u->getRoleNames()->all(), $u->teacher?->id);

        // সতর্কতা: $p['sections'] হলো প্রোফাইলের "দেখানোর অংশের নাম" (স্ট্রিং)। ভর্তি-ফর্মের সেকশন তালিকা তাই আলাদা নামে (allSections) পাঠানো হয়।
        $form = $this->formData();
        $canSensitive = $docSvc->canViewSensitive($u);
        $canVerify = $docSvc->canVerify($u);

        return view('students.show', $p + [
            'years' => $form['years'],
            'groups' => $form['groups'],
            'allSections' => $form['sections'],
            'canManage' => $u->can('students.update'),
            'canSensitive' => $canSensitive,
            'canVerify' => $canVerify,
            'docTypes' => StudentDocumentService::DOC_TYPES,
            'docStatuses' => StudentDocumentService::DOC_STATUSES,
            'documentsByType' => $student->documents()->with(['uploader', 'verifier'])->get()->keyBy('doc_type'),
            'verifications' => $canSensitive ? $student->verifications()->with('actor')->limit(30)->get() : collect(),
        ]);
    }

    public function enroll(Request $r, Student $student, EnrollmentService $svc)
    {
        $v = $r->validate([
            'academic_year_id' => 'required|exists:academic_years,id',
            'section_id' => 'required|exists:sections,id',
            'roll_no' => 'required|integer|min:1',
            'study_group_id' => 'nullable|exists:study_groups,id',
            'shift' => 'nullable|string|max:30',
        ]);
        try {
            $svc->enroll(
                $student,
                (int) $v['academic_year_id'],
                (int) $v['section_id'],
                (int) $v['roll_no'],
                $v['study_group_id'] ?? null,
                'regular',
                $r->user()->id,
                $v['shift'] ?? null
            );
        } catch (DomainException $e) {
            return back()->withErrors(['enroll' => $e->getMessage()]);
        }

        return back()->with('status', 'Enrolled. The ID is unchanged and the history was updated.');
    }

    public function left(Request $r, Student $student, PersonRegistry $reg)
    {
        $newStatus = $r->input('new_status', 'left');
        if (in_array($newStatus, ['inactive', 'transferred', 'graduated'], true)) {
            $date = $r->input('left_on') ?: today()->toDateString();
            $student->update([
                'status' => $newStatus,
                'left_on' => in_array($newStatus, ['transferred', 'graduated'], true) ? $date : $student->left_on,
            ]);
            PersonEvent::record('student', $student->id, $newStatus, $date, ['reason' => $r->input('reason')], $r->user()->id);
            AuditLog::record('student.status_changed', $student, null, ['status' => $newStatus, 'reason' => $r->input('reason')], $r->user()->id);

            return back()->with('status', 'Student status updated to "' . Student::STATUSES[$newStatus] . '". The ID and history are kept.');
        }

        $reg->markLeft($student, $r->input('left_on') ?: null, $r->input('reason'), $r->user()->id);

        return back()->with('status', 'Student marked as "Left". The ID and history are kept.');
    }

    public function readmit(Request $r, Student $student, PersonRegistry $reg)
    {
        $reg->readmit($student, $r->user()->id);

        return back()->with('status', 'Student re-activated.');
    }

    /**
     * Prepare normalized Student model attributes respecting dynamic field config,
     * auto-populating Guardian from Father/Mother, and syncing Present/Permanent address.
     *
     * @param  array<string, mixed>  $v
     * @param  array<string, array<string, mixed>>  $cfg
     * @return array<string, mixed>
     */
    private function prepareStudentAttributes(
        Request $r,
        array $v,
        array $cfg,
        bool $enforceEditable,
        ?Student $existing
    ): array {
        $canUse = function (string $cfgKey) use ($cfg, $enforceEditable, $existing): bool {
            if ($existing === null && empty($cfg[$cfgKey]['enabled'])) {
                return false;
            }
            if ($enforceEditable && $existing !== null && empty($cfg[$cfgKey]['editable'])) {
                return false;
            }

            return true;
        };

        $map = [
            'name' => 'name',
            'name_bn' => 'name_bn',
            'birth_certificate_no' => 'birth_certificate_no',
            'date_of_birth' => 'date_of_birth',
            'gender' => 'gender',
            'religion' => 'religion',
            'blood_group' => 'blood_group',
            'blood_hospital_name' => 'blood_hospital_name',
            'blood_test_date' => 'blood_test_date',
            'father_name' => 'father_name',
            'father_nid' => 'father_nid',
            'father_dob' => 'father_dob',
            'father_mobile' => 'father_mobile',
            'father_occupation' => 'father_occupation',
            'father_email' => 'father_email',
            'mother_name' => 'mother_name',
            'mother_nid' => 'mother_nid',
            'mother_dob' => 'mother_dob',
            'mother_mobile' => 'mother_mobile',
            'mother_occupation' => 'mother_occupation',
            'mother_email' => 'mother_email',
            'admission_no' => 'admission_no',
            'registration_no' => 'registration_no',
            'previous_school' => 'previous_school',
            'previous_class' => 'previous_class',
            'admitted_on' => 'admitted_on',
            'status' => 'student_status',
            'emergency_contact_name' => 'emergency_contact_name',
            'emergency_contact_relation' => 'emergency_contact_relation',
            'emergency_contact_mobile' => 'emergency_contact_mobile',
            'emergency_contact_alt_mobile' => 'emergency_contact_alt_mobile',
        ];

        $out = [];
        foreach ($map as $col => $cfgKey) {
            if (! $canUse($cfgKey)) {
                continue;
            }
            if ($r->exists($col) || array_key_exists($col, $v)) {
                $val = $v[$col] ?? null;
                $out[$col] = ($val === '') ? null : $val;
            }
        }

        // Dynamic Guardian Auto-Population (Module 4)
        $fatherName = $out['father_name'] ?? $existing?->father_name;
        $fatherNid = $out['father_nid'] ?? $existing?->father_nid;
        $fatherDob = $out['father_dob'] ?? $existing?->father_dob?->toDateString();
        $fatherMobile = $out['father_mobile'] ?? $existing?->father_mobile;
        $fatherOcc = $out['father_occupation'] ?? $existing?->father_occupation;

        $motherName = $out['mother_name'] ?? $existing?->mother_name;
        $motherNid = $out['mother_nid'] ?? $existing?->mother_nid;
        $motherDob = $out['mother_dob'] ?? $existing?->mother_dob?->toDateString();
        $motherMobile = $out['mother_mobile'] ?? $existing?->mother_mobile;
        $motherOcc = $out['mother_occupation'] ?? $existing?->mother_occupation;

        if ($canUse('guardian_type')) {
            $gType = $v['guardian_type'] ?? ($existing?->guardian_type ?? null);
            if ($gType === 'father') {
                $out['guardian_type'] = 'father';
                $out['guardian_name'] = $fatherName;
                $out['guardian_relation'] = 'Father';
                $out['guardian_relation_custom'] = null;
                $out['guardian_nid'] = $fatherNid;
                $out['guardian_dob'] = $fatherDob;
                $out['guardian_phone'] = $fatherMobile ?: ($v['guardian_phone'] ?? $existing?->guardian_phone);
                $out['guardian_occupation'] = $fatherOcc;
                $out['guardian_address'] = null;
            } elseif ($gType === 'mother') {
                $out['guardian_type'] = 'mother';
                $out['guardian_name'] = $motherName;
                $out['guardian_relation'] = 'Mother';
                $out['guardian_relation_custom'] = null;
                $out['guardian_nid'] = $motherNid;
                $out['guardian_dob'] = $motherDob;
                $out['guardian_phone'] = $motherMobile ?: ($v['guardian_phone'] ?? $existing?->guardian_phone);
                $out['guardian_occupation'] = $motherOcc;
                $out['guardian_address'] = null;
            } elseif ($gType === 'others') {
                $out['guardian_type'] = 'others';
                if ($canUse('other_guardian_details')) {
                    $out['guardian_name'] = ($v['guardian_name'] ?? '') !== '' ? $v['guardian_name'] : null;
                    $out['guardian_relation'] = ($v['guardian_relation'] ?? '') !== '' ? $v['guardian_relation'] : null;
                    $out['guardian_relation_custom'] = ($out['guardian_relation'] === 'Other' && ! empty($v['guardian_relation_custom']))
                        ? $v['guardian_relation_custom']
                        : null;
                    $out['guardian_nid'] = ($v['guardian_nid'] ?? '') !== '' ? $v['guardian_nid'] : null;
                    $out['guardian_dob'] = ($v['guardian_dob'] ?? '') !== '' ? $v['guardian_dob'] : null;
                    $out['guardian_occupation'] = ($v['guardian_occupation'] ?? '') !== '' ? $v['guardian_occupation'] : null;
                    $out['guardian_address'] = ($v['guardian_address'] ?? '') !== '' ? $v['guardian_address'] : null;
                }
                if ($canUse('guardian_phone') && ($r->exists('guardian_phone') || array_key_exists('guardian_phone', $v))) {
                    $out['guardian_phone'] = ($v['guardian_phone'] ?? '') !== '' ? $v['guardian_phone'] : null;
                }
            } elseif ($canUse('guardian_phone') && ($r->exists('guardian_phone') || array_key_exists('guardian_phone', $v))) {
                $out['guardian_phone'] = ($v['guardian_phone'] ?? '') !== '' ? $v['guardian_phone'] : null;
            }
        } elseif ($canUse('guardian_phone') && ($r->exists('guardian_phone') || array_key_exists('guardian_phone', $v))) {
            $out['guardian_phone'] = ($v['guardian_phone'] ?? '') !== '' ? $v['guardian_phone'] : null;
        }

        // Present & Permanent Address Normalization (Module 7)
        if ($canUse('present_address')) {
            if (is_array($v['present_address'] ?? null)) {
                $present = $this->cleanAddressArray($v['present_address']);
                $out['present_address'] = $present;
                $formatted = (new Student())->formatAddress($present);
                if ($formatted !== '') {
                    $out['address'] = mb_substr($formatted, 0, 255);
                } elseif (! empty($v['address'])) {
                    $out['address'] = $v['address'];
                }
            } elseif ($r->exists('address')) {
                $out['address'] = ($v['address'] ?? '') !== '' ? $v['address'] : null;
            }
        }

        if ($canUse('permanent_address')) {
            $same = $r->boolean('permanent_same_as_present');
            if ($r->exists('permanent_same_as_present') || is_array($v['permanent_address'] ?? null)) {
                $out['permanent_same_as_present'] = $same;
                if ($same) {
                    $out['permanent_address'] = $out['present_address'] ?? $existing?->present_address;
                } elseif (is_array($v['permanent_address'] ?? null)) {
                    $out['permanent_address'] = $this->cleanAddressArray($v['permanent_address']);
                }
            }
        }

        if ($r->exists('student_type') || array_key_exists('student_type', $v)) {
            $sType = ($v['student_type'] ?? 'new') === 'old' ? 'old' : 'new';
            $out['student_type'] = $sType;
            if ($sType === 'old') {
                $sFee = $v['session_fee_status'] ?? 'paid_before_live';
                $out['session_fee_status'] = in_array($sFee, ['paid_before_live', 'exempt'], true) ? $sFee : 'paid_before_live';
            } else {
                $out['session_fee_status'] = 'applicable';
            }
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $v
     */
    private function submitOpeningDueIfAny(Request $r, Student $student, array $v): ?OpeningDueRequest
    {
        if (! $student->isOldStudent()) {
            return null;
        }
        $months = (int) ($v['opening_due_months'] ?? 0);
        $amount = round((float) ($v['opening_due_amount'] ?? 0), 2);
        if ($months <= 0 && $amount <= 0) {
            return null;
        }

        $cur = $student->currentEnrollment();

        return OpeningDueRequest::create([
            'student_id' => $student->id,
            'enrollment_id' => $cur?->id,
            'submitted_by' => $r->user()?->id,
            'due_months' => $months,
            'estimated_amount' => $amount,
            'accountant_note' => $v['opening_due_note'] ?? null,
            'status' => 'pending_accountant',
        ]);
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return ?array<string, ?string>
     */
    private function cleanAddressArray(array $raw): ?array
    {
        $keys = ['division', 'district', 'upazila', 'post_office', 'village', 'postal_code', 'full_address'];
        $clean = [];
        $hasAny = false;
        foreach ($keys as $k) {
            $val = isset($raw[$k]) ? trim((string) $raw[$k]) : '';
            $clean[$k] = $val !== '' ? $val : null;
            if ($val !== '') {
                $hasAny = true;
            }
        }

        return $hasAny ? $clean : null;
    }

    /**
     * Store uploaded documents from registration/edit request.
     *
     * @param  array<string, array<string, mixed>>  $cfg
     */
    private function syncUploadedDocuments(Request $r, Student $student, array $cfg, StudentDocumentService $docSvc): void
    {
        $files = $r->file('documents', []);
        if (! is_array($files)) {
            return;
        }

        foreach (StudentDocumentService::DOC_TYPES as $docType => $meta) {
            if (empty($files[$docType])) {
                continue;
            }
            $cfgKey = 'doc_' . $docType;
            if (isset($cfg[$cfgKey]) && empty($cfg[$cfgKey]['enabled'])) {
                continue;
            }
            if (! empty($meta['only_others']) && $student->guardian_type !== 'others') {
                continue;
            }
            $docSvc->storeUpload($student, $docType, $files[$docType], $r->user()->id);
        }
    }

    private function formData(): array
    {
        return [
            'years' => AcademicYear::orderByDesc('starts_on')->get(),
            'classes' => SchoolClass::orderBy('numeric_level')->get(),
            'sections' => Section::with('schoolClass')->get()->sortBy(fn ($s) => [$s->schoolClass->numeric_level, $s->name])->values(),
            'groups' => StudyGroup::orderBy('name')->get(),
            'currentYear' => AcademicYear::current(),
        ];
    }
}
