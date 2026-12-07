<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\Enrollment;
use App\Models\Setting;
use App\Models\Student;
use App\Models\Teacher;
use App\Services\Staff\StaffRoleService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class IdCardController extends Controller
{
    public const PAGE_SIZES = [
        'A4' => 'A4 (210 × 297 mm)',
        'Letter' => 'Letter (8.5 × 11 in)',
        'Legal' => 'Legal (8.5 × 14 in)',
    ];

    public const PER_PAGE_OPTIONS = [
        4 => '4 cards / page (2×2)',
        6 => '6 cards / page (2×3)',
        8 => '8 cards / page (2×4)',
        9 => '9 cards / page (3×3)',
        10 => '10 cards / page (2×5)',
        12 => '12 cards / page (3×4)',
    ];

    public function student(Request $r, Student $student)
    {
        return $this->sheet(collect([$this->studentCard($student)]), $r, 'Student ID Card');
    }

    public function teacher(Request $r, Teacher $teacher)
    {
        return $this->sheet(collect([$this->teacherCard($teacher)]), $r, 'Staff ID Card');
    }

    /** একটি সেকশনের সব শিক্ষার্থীর কার্ড একসাথে প্রিন্ট */
    public function section(Request $r)
    {
        $year = AcademicYear::current();
        $cards = Enrollment::with('student.documents', 'section.schoolClass', 'academicYear')
            ->where('academic_year_id', $year?->id)
            ->where('section_id', (int) $r->query('section_id'))
            ->orderBy('roll_no')
            ->get()
            ->filter(fn ($e) => $e->student && $e->student->status === 'active')
            ->map(fn ($e) => $this->studentCard($e->student, $e))
            ->values();

        return $this->sheet($cards, $r, 'Section Student ID Cards');
    }

    /** সব (বা ফিল্টার করা) অ্যাক্টিভ শিক্ষার্থীর বাল্ক আইডি কার্ড প্রিন্ট/PDF */
    public function studentsBulk(Request $r)
    {
        $yearId = $r->filled('year_id') ? (int) $r->query('year_id') : AcademicYear::current()?->id;
        $classId = $r->filled('class_id') ? (int) $r->query('class_id') : null;
        $sectionId = $r->filled('section_id') ? (int) $r->query('section_id') : null;

        $query = Enrollment::with(['student.documents', 'section.schoolClass', 'academicYear'])
            ->whereHas('student', fn ($q) => $q->where('status', 'active'))
            ->when($yearId, fn ($q) => $q->where('academic_year_id', $yearId))
            ->when($sectionId, fn ($q) => $q->where('section_id', $sectionId))
            ->when($classId, fn ($q) => $q->whereHas('section', fn ($sq) => $sq->where('school_class_id', $classId)))
            ->orderBy('section_id')
            ->orderBy('roll_no');

        $cards = $query->get()
            ->map(fn ($e) => $this->studentCard($e->student, $e))
            ->values();

        return $this->sheet($cards, $r, 'Bulk Student ID Cards');
    }

    /** সব (বা গ্রুপ অনুযায়ী) অ্যাক্টিভ টিচার/স্টাফের বাল্ক আইডি কার্ড প্রিন্ট/PDF */
    public function teachersBulk(Request $r, StaffRoleService $roleSvc)
    {
        $group = $r->string('group')->toString() ?: 'all';
        $year = AcademicYear::current();

        $query = Teacher::with(['user.roles', 'documents'])
            ->where('status', 'active')
            ->whereDoesntHave('user.roles', fn ($rq) => $rq->whereIn('name', StaffRoleService::EXCLUDED_FROM_STAFF))
            ->when($group === 'head_teacher', fn ($q) => $q->whereHas('user.roles', fn ($rq) => $rq->where('name', 'head_teacher')))
            ->when($group === 'assistant_teacher', fn ($q) => $q->whereHas('user.roles', fn ($rq) => $rq->where('name', 'teacher')))
            ->when($group === 'class_teacher', fn ($q) => $q->whereHas('sectionsHeaded'))
            ->when($group === 'general_staff', fn ($q) => $q->where(function ($sq) {
                $sq->where('staff_category', 'staff')
                    ->orWhereHas('user.roles', fn ($rq) => $rq->whereNotIn('name', array_merge(StaffRoleService::EXCLUDED_FROM_STAFF, ['head_teacher', 'teacher'])));
            }))
            ->orderBy('id');

        $cards = $query->get()->map(fn ($t) => $this->teacherCard($t, $roleSvc))->values();

        return $this->sheet($cards, $r, 'Bulk Staff & Teacher ID Cards');
    }

    private function teacherCard(Teacher $teacher, ?StaffRoleService $roleSvc = null): array
    {
        $teacher->loadMissing(['user.roles', 'documents']);
        $photoDoc = $teacher->photoDocument();
        $roleLabel = $roleSvc ? $roleSvc->roleLabel($teacher->primaryRoleName()) : ($teacher->designation ?? 'Teacher');

        return [
            'uid' => $teacher->uid,
            'name' => $teacher->user->name ?? '',
            'line1' => $teacher->designation ?: $roleLabel,
            'line2' => 'Employee No: ' . $teacher->employee_no . ($teacher->blood_group ? ' | Blood: ' . $teacher->blood_group : ''),
            'photo' => $photoDoc ? route('teachers.documents.show', [$teacher->uid, $photoDoc->id]) : null,
        ];
    }

    private function studentCard(Student $s, ?Enrollment $e = null): array
    {
        $e ??= $s->currentEnrollment();
        $photoDoc = $s->photoDocument();

        return [
            'uid' => $s->uid,
            'name' => $s->name,
            'line1' => $e ? $e->section->label() . ' | Roll ' . $e->roll_no : '',
            'line2' => $e ? 'Session ' . $e->academicYear->name . ($s->blood_group ? ' | Blood: ' . $s->blood_group : '') : ($s->blood_group ? 'Blood: ' . $s->blood_group : ''),
            'photo' => $photoDoc ? route('students.documents.show', [$s->uid, $photoDoc->id]) : null,
        ];
    }

    private function sheet(Collection $cards, Request $r, string $title = 'ID Cards')
    {
        $pageSize = array_key_exists((string) $r->query('page_size', 'A4'), self::PAGE_SIZES)
            ? (string) $r->query('page_size', 'A4')
            : 'A4';

        $perPage = (int) $r->query('per_page', 8);
        if (! array_key_exists($perPage, self::PER_PAGE_OPTIONS)) {
            $perPage = 8;
        }

        $cols = in_array($perPage, [9, 12], true) ? 3 : 2;

        return view('idcard.sheet', [
            'cards' => $cards,
            'school' => Setting::get('school.name', 'School Name'),
            'title' => $title,
            'pageSize' => $pageSize,
            'perPage' => $perPage,
            'cols' => $cols,
            'pageSizes' => self::PAGE_SIZES,
            'perPageOptions' => self::PER_PAGE_OPTIONS,
        ]);
    }
}
