<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Subject;
use App\Services\Fees\FeeReports;
use App\Services\Fees\FeeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * বিষয়ভিত্তিক রেজাল্ট এন্ট্রি ও CSV ইমপোর্ট:
 * সাধারণ টিচার কেবল নিজের নির্ধারিত ক্লাস ও বিষয়ের নম্বর এন্ট্রি/ইমপোর্ট করতে পারবেন;
 * অন্য ক্লাস বা অন্য বিষয়ে হাত দিলে 403।
 */
class ResultsController extends Controller
{
    public function index(Request $r)
    {
        $u = $r->user();
        $year = AcademicYear::current();
        $isManager = $u->hasAnyRole(['super_admin', 'principal', 'head_teacher']);

        $exams = $year
            ? Exam::query()->where('academic_year_id', $year->id)->orderByDesc('id')->get()
            : collect();

        $allowedAssignments = collect();
        if ($year) {
            if ($isManager) {
                $sections = Section::with('schoolClass')->get()->sortBy(fn ($s) => [$s->schoolClass->numeric_level, $s->name])->values();
                $subjects = Subject::orderBy('name')->get();
                foreach ($sections as $sec) {
                    foreach ($subjects as $sub) {
                        $allowedAssignments->push((object) [
                            'section_id' => $sec->id,
                            'school_class_id' => $sec->school_class_id,
                            'subject_id' => $sub->id,
                            'section_label' => $sec->label(),
                            'subject_name' => $sub->name . ' (' . $sub->code . ')',
                        ]);
                    }
                }
            } elseif ($u->teacher) {
                $allowedAssignments = DB::table('class_subject_teacher')
                    ->where('academic_year_id', $year->id)
                    ->where('teacher_id', $u->teacher->id)
                    ->join('sections', 'sections.id', '=', 'class_subject_teacher.section_id')
                    ->join('school_classes', 'school_classes.id', '=', 'sections.school_class_id')
                    ->join('subjects', 'subjects.id', '=', 'class_subject_teacher.subject_id')
                    ->orderBy('school_classes.numeric_level')
                    ->orderBy('sections.name')
                    ->orderBy('subjects.name')
                    ->get([
                        'class_subject_teacher.section_id',
                        'sections.school_class_id',
                        'class_subject_teacher.subject_id',
                        DB::raw("CONCAT(school_classes.name, ' - ', sections.name) as section_label"),
                        DB::raw("CONCAT(subjects.name, ' (', subjects.code, ')') as subject_name"),
                    ]);
            }
        }

        $examId = (int) $r->query('exam_id', $exams->first()?->id ?? 0);
        $exam = $exams->firstWhere('id', $examId) ?? $exams->first();

        if ($exam) {
            $allowedAssignments = $allowedAssignments->filter(fn ($a) => $exam->appliesToClass((int) $a->school_class_id))->values();
        }

        $pairKey = (string) $r->query('assignment', '');
        $selectedAssignment = $allowedAssignments->first(function ($a) use ($pairKey) {
            return $a->section_id . ':' . $a->subject_id === $pairKey;
        }) ?? $allowedAssignments->first();

        $section = $selectedAssignment ? Section::with('schoolClass')->find($selectedAssignment->section_id) : null;
        $subject = $selectedAssignment ? Subject::find($selectedAssignment->subject_id) : null;

        $rows = collect();
        $limits = ['cq' => 0.0, 'mcq' => 0.0, 'pr' => 0.0];
        if ($year && $exam && $section && $subject) {
            $limits = $this->subjectLimits($exam->id, $subject);

            $enrollments = Enrollment::query()
                ->with('student')
                ->where('academic_year_id', $year->id)
                ->where('section_id', $section->id)
                ->whereHas('student', fn ($q) => $q->where('status', 'active'))
                ->orderBy('roll_no')
                ->get();

            $marks = DB::table('marks')
                ->where('exam_id', $exam->id)
                ->where('subject_id', $subject->id)
                ->whereIn('enrollment_id', $enrollments->pluck('id'))
                ->get()
                ->keyBy('enrollment_id');

            $rows = $enrollments->map(fn ($e) => [
                'enrollment' => $e,
                'student' => $e->student,
                'mark' => $marks->get($e->id),
            ]);
        }

        $classes = SchoolClass::orderBy('numeric_level')->get();

        return view('results.index', [
            'year' => $year,
            'isManager' => $isManager,
            'classes' => $classes,
            'exams' => $exams,
            'exam' => $exam,
            'assignments' => $allowedAssignments,
            'selectedAssignment' => $selectedAssignment,
            'section' => $section,
            'subject' => $subject,
            'limits' => $limits,
            'rows' => $rows,
        ]);
    }

    public function storeExam(Request $r, FeeService $fees)
    {
        abort_unless($r->user()->hasAnyRole(['super_admin', 'principal', 'head_teacher']), 403);
        $year = AcademicYear::current();
        if (! $year) {
            return back()->withErrors(['exam' => 'Create an academic year first.']);
        }
        $v = $r->validate([
            'name' => 'required|string|max:100',
            'class_ids' => 'nullable|array',
            'class_ids.*' => 'integer|exists:school_classes,id',
            'exam_fee' => 'nullable|numeric|min:0',
            'fee_due_date' => 'nullable|date',
        ]);

        $classIds = array_values(array_unique(array_map('intval', $v['class_ids'] ?? [])));
        $feeAmount = isset($v['exam_fee']) && $v['exam_fee'] !== '' ? round((float) $v['exam_fee'], 2) : null;
        $dueDate = ($v['fee_due_date'] ?? null) ?: today()->addDays(10)->toDateString();

        $exam = Exam::updateOrCreate(
            ['academic_year_id' => $year->id, 'name' => trim($v['name'])],
            [
                'target_class_ids' => $classIds !== [] ? $classIds : null,
                'exam_fee' => $feeAmount && $feeAmount > 0 ? $feeAmount : null,
                'fee_due_date' => $feeAmount && $feeAmount > 0 ? $dueDate : null,
            ]
        );

        $msg = "Exam ready: {$exam->name}";
        if ($feeAmount && $feeAmount > 0) {
            $charged = $fees->chargeExamForClasses($exam, $classIds, $feeAmount, $dueDate, $r->user()->id);
            $msg .= ". Exam fee (৳ " . number_format($feeAmount, 2) . ") billed to {$charged} student(s) in the selected class(es).";
        }

        return redirect()->route('results.index', ['exam_id' => $exam->id])->with('status', $msg);
    }

    public function saveMarks(Request $r)
    {
        $v = $r->validate([
            'exam_id' => 'required|integer|exists:exams,id',
            'section_id' => 'required|integer|exists:sections,id',
            'subject_id' => 'required|integer|exists:subjects,id',
            'marks' => 'nullable|array',
        ]);

        $exam = Exam::findOrFail($v['exam_id']);
        $this->authorizeScope($r->user(), (int) $exam->academic_year_id, (int) $v['section_id'], (int) $v['subject_id']);

        $subject = Subject::findOrFail($v['subject_id']);
        $limits = $this->subjectLimits($exam->id, $subject);

        $validEnrollments = Enrollment::query()
            ->where('academic_year_id', $exam->academic_year_id)
            ->where('section_id', $v['section_id'])
            ->pluck('id')
            ->flip();

        $saved = 0;
        foreach (($v['marks'] ?? []) as $enrollmentId => $row) {
            $eid = (int) $enrollmentId;
            if (! $validEnrollments->has($eid) || ! is_array($row)) {
                continue;
            }
            $this->upsertMark($eid, $exam->id, $subject->id, $row, $limits, $r->user()->id);
            $saved++;
        }

        return back()->with('status', "Saved marks for {$saved} student(s).");
    }

    public function importCsv(Request $r)
    {
        $v = $r->validate([
            'exam_id' => 'required|integer|exists:exams,id',
            'section_id' => 'required|integer|exists:sections,id',
            'subject_id' => 'required|integer|exists:subjects,id',
            'csv' => 'required|file|max:2048',
        ]);

        $exam = Exam::findOrFail($v['exam_id']);
        $this->authorizeScope($r->user(), (int) $exam->academic_year_id, (int) $v['section_id'], (int) $v['subject_id']);

        $subject = Subject::findOrFail($v['subject_id']);
        $limits = $this->subjectLimits($exam->id, $subject);

        $byUid = Enrollment::query()
            ->with('student')
            ->where('academic_year_id', $exam->academic_year_id)
            ->where('section_id', $v['section_id'])
            ->get()
            ->filter(fn ($e) => $e->student !== null)
            ->keyBy(fn ($e) => strtoupper($e->student->uid));

        $lines = preg_split('/\r\n|\n|\r/', file_get_contents($r->file('csv')->getRealPath()) ?: '');
        $imported = 0;
        $skipped = [];

        foreach ($lines as $idx => $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $cols = array_map('trim', str_getcsv($line));
            if ($idx === 0 && isset($cols[0]) && stripos($cols[0], 'uid') !== false) {
                continue;
            }
            $uid = strtoupper($cols[0] ?? '');
            $enrollment = $byUid->get($uid);
            if (! $enrollment) {
                $skipped[] = $uid ?: ('row ' . ($idx + 1));
                continue;
            }

            $row = [
                'cq' => $cols[1] ?? null,
                'mcq' => $cols[2] ?? null,
                'practical' => $cols[3] ?? null,
                'absent' => in_array(strtolower((string) ($cols[4] ?? '')), ['1', 'true', 'yes', 'absent'], true),
            ];
            $this->upsertMark($enrollment->id, $exam->id, $subject->id, $row, $limits, $r->user()->id);
            $imported++;
        }

        $msg = "Imported {$imported} mark row(s) for {$subject->name}.";
        if ($skipped) {
            $msg .= ' Skipped (not in this section): ' . implode(', ', array_slice($skipped, 0, 5));
        }

        return back()->with('status', $msg);
    }

    public function templateCsv(Request $r)
    {
        $v = $r->validate([
            'exam_id' => 'required|integer|exists:exams,id',
            'section_id' => 'required|integer|exists:sections,id',
            'subject_id' => 'required|integer|exists:subjects,id',
        ]);

        $exam = Exam::findOrFail($v['exam_id']);
        $this->authorizeScope($r->user(), (int) $exam->academic_year_id, (int) $v['section_id'], (int) $v['subject_id']);

        $enrollments = Enrollment::query()
            ->with('student')
            ->where('academic_year_id', $exam->academic_year_id)
            ->where('section_id', $v['section_id'])
            ->whereHas('student', fn ($q) => $q->where('status', 'active'))
            ->orderBy('roll_no')
            ->get();

        $rows = $enrollments->map(fn ($e) => [$e->student->uid, '', '', '', '0'])->all();
        $csv = FeeReports::csv(['uid', 'cq', 'mcq', 'practical', 'absent'], $rows);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="marks-template.csv"',
        ]);
    }

    private function authorizeScope($user, int $yearId, int $sectionId, int $subjectId): void
    {
        if ($user->hasAnyRole(['super_admin', 'principal', 'head_teacher'])) {
            return;
        }

        $teacherId = $user->teacher?->id;
        $assigned = $teacherId && DB::table('class_subject_teacher')
            ->where('academic_year_id', $yearId)
            ->where('section_id', $sectionId)
            ->where('subject_id', $subjectId)
            ->where('teacher_id', $teacherId)
            ->exists();

        abort_unless($assigned, 403, 'You can only enter or import results for subjects and classes assigned to you.');
    }

    /** @return array{cq: float, mcq: float, pr: float} */
    private function subjectLimits(int $examId, Subject $subject): array
    {
        $es = DB::table('exam_subjects')->where('exam_id', $examId)->where('subject_id', $subject->id)->first();

        return [
            'cq' => (float) ($es->cq ?? $subject->board_cq),
            'mcq' => (float) ($es->mcq ?? $subject->board_mcq),
            'pr' => (float) ($es->practical ?? $subject->board_practical),
        ];
    }

    private function upsertMark(int $enrollmentId, int $examId, int $subjectId, array $row, array $limits, int $userId): void
    {
        $absent = ! empty($row['absent']);
        $norm = function ($val, float $max) use ($absent): ?float {
            if ($absent || $val === null || $val === '') {
                return null;
            }
            $n = max(0.0, (float) $val);

            return $max > 0 ? min($n, $max) : $n;
        };

        $payload = [
            'cq' => $limits['cq'] > 0 ? $norm($row['cq'] ?? null, $limits['cq']) : null,
            'mcq' => $limits['mcq'] > 0 ? $norm($row['mcq'] ?? null, $limits['mcq']) : null,
            'practical' => $limits['pr'] > 0 ? $norm($row['practical'] ?? null, $limits['pr']) : null,
            'is_absent' => $absent,
            'entered_by' => $userId,
            'updated_at' => now(),
        ];

        $exists = DB::table('marks')->where(['enrollment_id' => $enrollmentId, 'exam_id' => $examId, 'subject_id' => $subjectId])->exists();
        if ($exists) {
            DB::table('marks')->where(['enrollment_id' => $enrollmentId, 'exam_id' => $examId, 'subject_id' => $subjectId])->update($payload);
        } else {
            DB::table('marks')->insert($payload + ['enrollment_id' => $enrollmentId, 'exam_id' => $examId, 'subject_id' => $subjectId, 'created_at' => now()]);
        }
    }
}
