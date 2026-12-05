<?php

namespace App\Services\Domain;

use App\Models\Attendance;
use App\Models\FeeInvoice;
use App\Models\FeePayment;
use App\Models\Student;
use App\Services\Fees\FeeService;
use App\Services\Scan\ScanAccess;
use Illuminate\Support\Facades\DB;

/**
 * স্ক্যান করা শিক্ষার্থীর প্রোফাইল। যে অংশ দেখার অনুমতি নেই, সেই ডেটা তৈরিই হয় না।
 */
class ScanProfile
{
    /**
     * @param  list<string>  $roles       স্ক্যানকারীর রোল
     * @param  ?int  $teacherId           স্ক্যানকারী টিচার হলে তার teachers.id
     * @return array{student: Student, sections: list<string>, data: array<string, mixed>}
     */
    public function forStudent(Student $s, array $roles, ?int $teacherId = null): array
    {
        $cur = $s->currentEnrollment();
        $isHead = $teacherId !== null && $cur && (int) $cur->section->class_teacher_id === $teacherId;
        $isSubject = $teacherId !== null && $cur && DB::table('class_subject_teacher')
            ->where('section_id', $cur->section_id)->where('academic_year_id', $cur->academic_year_id)
            ->where('teacher_id', $teacherId)->exists();

        $sections = ScanAccess::sections($roles, $isHead, $isSubject);
        $has = fn (string $k) => in_array($k, $sections, true);
        $canSensitive = array_intersect($roles, ['super_admin', 'principal', 'head_teacher']) !== [];
        $photoDoc = $s->photoDocument();
        $d = [];

        if ($has('identity')) {
            $d['identity'] = [
                'uid' => $s->uid,
                'name' => $s->name,
                'name_bn' => $s->name_bn,
                'status' => $s->status,
                'status_label' => $s->statusLabel(),
                'registration_status' => $canSensitive ? ($s->registration_status ?? 'approved') : null,
                'registration_status_label' => $canSensitive ? $s->registrationStatusLabel() : null,
                'gender' => $canSensitive ? $s->gender : null,
                'religion' => $canSensitive ? $s->religion : null,
                'blood_group' => $canSensitive ? $s->blood_group : null,
                'blood_hospital_name' => $canSensitive ? $s->blood_hospital_name : null,
                'blood_test_date' => $canSensitive ? $s->blood_test_date?->toDateString() : null,
                'admission_no' => $canSensitive ? $s->admission_no : null,
                'registration_no' => $canSensitive ? $s->registration_no : null,
                'birth_certificate_no' => $canSensitive ? $s->birth_certificate_no : null,
                'can_sensitive' => $canSensitive,
                'photo' => $s->photo_path,
                'photo_url' => $photoDoc ? route('students.documents.show', [$s->uid, $photoDoc->id]) : null,
            ];
        }
        if ($has('contact')) {
            $presentFormatted = $s->formatAddress($s->present_address) ?: $s->address;
            $permanentFormatted = $s->permanent_same_as_present
                ? $presentFormatted
                : ($s->formatAddress($s->permanent_address) ?: null);

            $d['contact'] = [
                'father' => $s->father_name,
                'father_nid' => $canSensitive ? $s->father_nid : null,
                'father_dob' => $s->father_dob?->toDateString(),
                'father_mobile' => $s->father_mobile,
                'father_occupation' => $s->father_occupation,
                'father_email' => $s->father_email,
                'mother' => $s->mother_name,
                'mother_nid' => $canSensitive ? $s->mother_nid : null,
                'mother_dob' => $s->mother_dob?->toDateString(),
                'mother_mobile' => $s->mother_mobile,
                'mother_occupation' => $s->mother_occupation,
                'mother_email' => $s->mother_email,
                'guardian_type' => $s->guardian_type,
                'guardian_name' => $s->guardian_name,
                'guardian_relation' => $s->guardian_relation === 'Other' && $s->guardian_relation_custom
                    ? $s->guardian_relation_custom
                    : $s->guardian_relation,
                'guardian_nid' => $canSensitive ? $s->guardian_nid : null,
                'guardian_dob' => $s->guardian_dob?->toDateString(),
                'guardian_phone' => $s->guardian_phone,
                'guardian_occupation' => $s->guardian_occupation,
                'guardian_address' => $s->guardian_address,
                'address' => $presentFormatted,
                'permanent_address' => $permanentFormatted,
                'permanent_same_as_present' => (bool) $s->permanent_same_as_present,
                'emergency_contact_name' => $s->emergency_contact_name,
                'emergency_contact_relation' => $s->emergency_contact_relation,
                'emergency_contact_mobile' => $s->emergency_contact_mobile,
                'emergency_contact_alt_mobile' => $s->emergency_contact_alt_mobile,
                'dob' => $s->date_of_birth?->toDateString(),
                'can_sensitive' => $canSensitive,
            ];
        }
        if ($has('class')) {
            $d['class'] = $cur ? [
                'label' => $cur->section->label(), 'roll' => $cur->roll_no, 'group' => $cur->studyGroup->name ?? null,
                'shift' => $cur->shift, 'type' => $cur->student_type, 'year' => $cur->academicYear->name,
            ] : null;
        }
        if ($has('admission')) {
            $d['admission'] = [
                'admitted_on' => $s->admitted_on?->toDateString(),
                'left_on' => $s->left_on?->toDateString(),
                'admission_no' => $s->admission_no,
                'previous_school' => $s->previous_school,
                'previous_class' => $s->previous_class,
            ];
        }
        if ($has('attendance')) {
            $month = today()->format('Y-m');
            $recs = Attendance::query()->where('person_type', 'student')->where('person_id', $s->id)
                ->where('attendance_date', '>=', $month . '-01')->orderByDesc('attendance_date')->get();
            $d['attendance'] = [
                'month' => $month, 'present' => $recs->where('status', 'present')->count(), 'late' => $recs->where('status', 'late')->count(),
                'recent' => $recs->take(7)->map(fn ($r) => ['date' => $r->attendance_date->toDateString(), 'status' => $r->status, 'in' => \App\Support\SchoolTime::fmt($r->check_in_at)])->values()->all(),
            ];
        }
        if ($has('results')) {
            $d['results'] = (new StudentResults())->forStudent($s);
        }
        if ($has('history')) {
            $d['history'] = [
                'enrollments' => $s->enrollments()->with(['academicYear', 'section.schoolClass', 'studyGroup'])->get()
                    ->sortBy(fn ($e) => $e->academicYear->starts_on)
                    ->map(fn ($e) => ['year' => $e->academicYear->name, 'class' => $e->section->label(), 'roll' => $e->roll_no, 'group' => $e->studyGroup->name ?? null])->values()->all(),
                'events' => $s->events()->get()->map(fn ($ev) => ['on' => $ev->occurred_on->toDateString(), 'event' => $ev->event, 'details' => $ev->details])->all(),
            ];
        }

        if ($has('dues_status') || $has('dues_detail') || $has('collect_fee')) {
            $svc = new FeeService();
            $invoices = FeeInvoice::query()->whereHas('enrollment', fn ($q) => $q->where('student_id', $s->id))->orderBy('due_date')->get();
            $rows = $invoices->map(fn ($inv) => ['invoice' => $inv, 'sum' => $svc->summary($inv)]);
            $totalDue = round($rows->sum(fn ($r) => $r['sum']['due']), 2);
            if ($has('dues_status')) {
                $d['dues_status'] = ['has_due' => $totalDue > 0.004];
            }
            if ($has('dues_detail')) {
                $d['dues_detail'] = ['total_due' => $totalDue, 'invoices' => $rows->all()];
            }
            if ($has('collect_fee')) {
                $d['collect_fee'] = ['open' => $rows->filter(fn ($r) => $r['sum']['due'] > 0.004)->values()->all()];
            }
        }
        if ($has('payments')) {
            $d['payments'] = FeePayment::query()->with('invoice')
                ->whereHas('invoice.enrollment', fn ($q) => $q->where('student_id', $s->id))
                ->orderByDesc('paid_at')->limit(10)->get()->all();
        }

        // সবসময় একই ক্রমে (ScanAccess::ALL অনুযায়ী)
        $ordered = [];
        foreach (ScanAccess::ALL as $k) {
            if (array_key_exists($k, $d)) {
                $ordered[$k] = $d[$k];
            }
        }

        return ['student' => $s, 'sections' => $sections, 'data' => $ordered];
    }
}
