<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\ExamRoutine;
use App\Models\Setting;
use App\Models\Student;
use App\Services\Exams\AdmitCardService;
use Illuminate\Http\Request;

class AdmitCardController extends Controller
{
    public function index(Request $r, AdmitCardService $admitSvc)
    {
        $u = $r->user();
        $year = AcademicYear::current();
        $exams = $year
            ? Exam::query()->where('academic_year_id', $year->id)->orderByDesc('id')->get()
            : collect();

        $selectedExam = $exams->firstWhere('id', (int) $r->query('exam_id')) ?? $exams->first();
        $rows = [];

        if ($selectedExam && $year) {
            $enrollments = Enrollment::query()
                ->with(['student.documents', 'section.schoolClass'])
                ->where('academic_year_id', $year->id)
                ->where('status', 'active')
                ->whereHas('student', fn ($q) => $q->where('status', 'active'))
                ->orderBy('section_id')
                ->orderBy('roll_no')
                ->get()
                ->filter(fn ($e) => $selectedExam->appliesToClass((int) $e->section->school_class_id));

            // If a student user logs in, only show their own admit card status
            if ($u->hasRole('student') && ! $u->hasAnyRole(['super_admin', 'principal', 'head_teacher', 'accountant', 'teacher'])) {
                $enrollments = $enrollments->filter(fn ($e) => (int) ($e->student?->user_id ?? 0) === (int) $u->id);
            }

            foreach ($enrollments as $enr) {
                $elig = $admitSvc->eligibility($enr->student, $selectedExam);
                $rows[] = [
                    'student' => $enr->student,
                    'enrollment' => $enr,
                    'eligibility' => $elig,
                ];
            }
        }

        return view('admit_cards.index', [
            'exams' => $exams,
            'selectedExam' => $selectedExam,
            'rows' => $rows,
            'canRequestOverride' => $u->can('fees.collect') || $u->can('fees.invoice'),
            'canReviewOverride' => $u->hasAnyRole(['super_admin', 'principal', 'head_teacher']),
        ]);
    }

    public function show(Request $r, Student $student, Exam $exam, AdmitCardService $admitSvc)
    {
        $u = $r->user();
        $isOwnStudent = $u->hasRole('student') && (int) ($student->user_id ?? 0) === (int) $u->id;
        abort_unless(
            $isOwnStudent
            || $u->can('admitcards.print')
            || $u->can('students.view')
            || $u->hasAnyRole(['super_admin', 'principal', 'head_teacher', 'accountant']),
            403
        );

        $elig = $admitSvc->eligibility($student, $exam);
        if (! $elig['eligible']) {
            return response()->view('admit_cards.blocked', [
                'student' => $student,
                'exam' => $exam,
                'eligibility' => $elig,
                'canRequestOverride' => $u->can('fees.collect') || $u->can('fees.invoice'),
            ], 403);
        }

        $enrollment = $student->enrollments()
            ->with(['section.schoolClass', 'academicYear', 'studyGroup'])
            ->where('academic_year_id', $exam->academic_year_id)
            ->first() ?? $student->currentEnrollment();

        $photoDoc = $student->photoDocument();
        $examRoutine = $enrollment?->section?->school_class_id
            ? ExamRoutine::with('subject')
                ->where('exam_id', $exam->id)
                ->where('school_class_id', $enrollment->section->school_class_id)
                ->orderBy('exam_date')
                ->orderBy('start_time')
                ->get()
            : collect();

        return view('admit_cards.print', [
            'school' => Setting::get('school.name', 'School Name'),
            'student' => $student,
            'exam' => $exam,
            'enrollment' => $enrollment,
            'eligibility' => $elig,
            'photoUrl' => $photoDoc ? route('students.documents.show', [$student->uid, $photoDoc->id]) : null,
            'examRoutine' => $examRoutine,
        ]);
    }
}
