<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\Enrollment;
use App\Models\Section;
use App\Models\Setting;
use App\Models\Teacher;
use App\Models\TeacherLeave;
use App\Services\Attendance\AttendanceService;
use App\Services\Attendance\HolidayCalendar;
use App\Support\AttendanceReportPdf;
use App\Support\SchoolTime;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class AttendancePrintController extends Controller
{
    public function index(Request $r)
    {
        $u = $r->user();
        abort_unless($u && $u->can('attendance.print'), 403, 'You do not have permission to print attendance PDFs.');

        $sections = Section::with('schoolClass')
            ->get()
            ->sortBy(fn ($s) => [$s->schoolClass->numeric_level, $s->name])
            ->values();

        $canSeeHead = $u->hasAnyRole(['super_admin', 'principal']);
        $teachers = Teacher::attendanceTracked()
            ->with(['user.roles'])
            ->where('status', 'active')
            ->when(! $canSeeHead && $u->hasRole('head_teacher'), fn ($q) => $q->whereDoesntHave('user.roles', fn ($rq) => $rq->where('name', 'head_teacher')))
            ->orderBy('employee_no')
            ->get();

        return view('attendance.print-center', [
            'sections' => $sections,
            'teachers' => $teachers,
            'today' => today()->toDateString(),
            'currentMonth' => today()->format('Y-m'),
        ]);
    }

    public function pdf(Request $r, AttendanceService $svc, HolidayCalendar $cal)
    {
        $u = $r->user();
        abort_unless($u && $u->can('attendance.print'), 403, 'You do not have permission to print attendance PDFs.');

        $v = $r->validate([
            'type' => ['required', 'in:teacher,student'],
            'period' => ['required', 'in:daily,monthly'],
            'date' => ['nullable', 'date'],
            'month' => ['nullable', 'regex:/^\d{4}-\d{2}$/'],
            'section_id' => ['nullable', 'integer'],
            'teacher_uid' => ['nullable', 'string', 'max:40'],
            'download' => ['nullable', 'boolean'],
        ]);

        $type = (string) $v['type'];
        $period = (string) $v['period'];
        $date = ! empty($v['date']) ? Carbon::parse($v['date'])->toDateString() : today()->toDateString();
        $month = ! empty($v['month']) ? (string) $v['month'] : today()->format('Y-m');
        $download = $r->boolean('download');

        $baseMeta = [
            'school_name' => (string) Setting::get('school.name', 'School Management System'),
            'school_address' => trim((string) Setting::get('school.address', '')) ?: null,
            'school_phone' => trim((string) Setting::get('school.phone', '')) ?: null,
            'generated_at' => now()->setTimezone(SchoolTime::timezone())->format('d M Y, h:i A'),
            'generated_by' => (string) ($u->name ?? 'Staff'),
        ];

        if ($type === 'teacher' && $period === 'daily') {
            [$doc, $filename] = $this->buildTeacherDaily($u, $date, $cal, $baseMeta);
        } elseif ($type === 'teacher' && $period === 'monthly') {
            $teacherUid = trim((string) ($v['teacher_uid'] ?? ''));
            if ($teacherUid !== '') {
                [$doc, $filename] = $this->buildSingleTeacherMonthly($u, $teacherUid, $month, $cal, $baseMeta);
            } else {
                [$doc, $filename] = $this->buildTeacherMonthly($u, $month, $cal, $baseMeta);
            }
        } elseif ($type === 'student' && $period === 'daily') {
            $sectionId = ! empty($v['section_id']) ? (int) $v['section_id'] : null;
            [$doc, $filename] = $this->buildStudentDaily($date, $sectionId, $svc, $cal, $baseMeta);
        } else {
            $sectionId = ! empty($v['section_id']) ? (int) $v['section_id'] : null;
            [$doc, $filename] = $this->buildStudentMonthly($month, $sectionId, $cal, $baseMeta);
        }

        $binary = AttendanceReportPdf::render($doc);
        $disposition = $download ? 'attachment' : 'inline';

        return response($binary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "{$disposition}; filename=\"{$filename}\"",
            'Cache-Control' => 'private, max-age=30',
        ]);
    }

    /**
     * @param  array<string, mixed>  $baseMeta
     * @return array{0: array<string, mixed>, 1: string}
     */
    private function buildTeacherDaily($u, string $date, HolidayCalendar $cal, array $baseMeta): array
    {
        $holiday = $cal->forDate($date);
        $canSeeHead = $u->hasAnyRole(['super_admin', 'principal']);
        $teachers = Teacher::attendanceTracked()
            ->with(['user.roles', 'attendanceShift'])
            ->where('status', 'active')
            ->when(! $canSeeHead && $u->hasRole('head_teacher'), fn ($q) => $q->whereDoesntHave('user.roles', fn ($rq) => $rq->where('name', 'head_teacher')))
            ->orderBy('employee_no')
            ->get();

        $recs = Attendance::with('shift')
            ->where('person_type', 'teacher')
            ->whereDate('attendance_date', $date)
            ->whereIn('person_id', $teachers->pluck('id'))
            ->get()
            ->keyBy('person_id');

        $leaves = TeacherLeave::query()
            ->whereIn('teacher_id', $teachers->pluck('id'))
            ->whereDate('leave_date', $date)
            ->get()
            ->keyBy('teacher_id');

        $rows = [];
        $counts = ['present' => 0, 'late' => 0, 'absent' => 0, 'leave' => 0, 'incomplete' => 0, 'holiday' => 0];
        $sl = 1;

        foreach ($teachers as $t) {
            $rec = $recs->get($t->id);
            if ($rec) {
                $status = $rec->status;
            } elseif ($leaves->has($t->id)) {
                $status = 'leave';
            } elseif ($holiday) {
                $status = 'holiday';
            } else {
                $status = 'absent';
            }

            if ($status === 'present') {
                $counts['present']++;
            } elseif ($status === 'late') {
                $counts['late']++;
            } elseif ($status === 'leave') {
                $counts['leave']++;
            } elseif ($status === 'incomplete_punch') {
                $counts['incomplete']++;
            } elseif ($status === 'holiday') {
                $counts['holiday']++;
            } else {
                $counts['absent']++;
            }

            $notes = [];
            if ($rec && $rec->late_minutes > 0) {
                $notes[] = 'Late +' . $rec->late_minutes . 'm';
            }
            if ($rec && $rec->early_leave_minutes > 0) {
                $notes[] = 'Early -' . $rec->early_leave_minutes . 'm';
            }
            if ($rec && $rec->is_manual_override) {
                $notes[] = 'Manual';
            }

            $rows[] = [
                (string) $sl++,
                (string) $t->uid,
                (string) ($t->user->name ?? '-'),
                (string) ($t->designation ?: 'Teacher'),
                ucfirst(str_replace('_', ' ', $status)),
                $rec?->check_in_at ? SchoolTime::fmt($rec->check_in_at) : '-',
                $rec?->check_out_at ? SchoolTime::fmt($rec->check_out_at) : '-',
                $notes !== [] ? implode(', ', $notes) : ($holiday ? (string) $holiday['title'] : '-'),
            ];
        }

        $dateLabel = Carbon::parse($date)->format('d M Y (l)');
        $summary = [
            'Total Staff: ' . $teachers->count(),
            'Present: ' . $counts['present'],
            'Late: ' . $counts['late'],
            'Absent: ' . $counts['absent'],
            'Leave: ' . $counts['leave'],
        ];
        if ($counts['incomplete'] > 0) {
            $summary[] = 'Incomplete: ' . $counts['incomplete'];
        }
        if ($holiday) {
            $summary[] = 'Holiday: ' . $holiday['title'];
        }

        $doc = array_merge($baseMeta, [
            'title' => 'DAILY TEACHER & STAFF ATTENDANCE REPORT',
            'subtitle' => 'Date: ' . $dateLabel,
            'summary_items' => $summary,
            'sections' => [[
                'heading' => 'Teacher & Staff Attendance Register',
                'subheading' => $date,
                'columns' => [
                    ['label' => 'SL', 'width' => 26, 'align' => 'right'],
                    ['label' => 'ID', 'width' => 62],
                    ['label' => 'Name', 'width' => 135],
                    ['label' => 'Designation', 'width' => 88],
                    ['label' => 'Status', 'width' => 64],
                    ['label' => 'In Time', 'width' => 54, 'align' => 'right'],
                    ['label' => 'Out Time', 'width' => 54, 'align' => 'right'],
                    ['label' => 'Remarks', 'width' => 78],
                ],
                'rows' => $rows,
            ]],
        ]);

        return [$doc, "Teacher-Attendance-Daily-{$date}.pdf"];
    }

    /**
     * @param  array<string, mixed>  $baseMeta
     * @return array{0: array<string, mixed>, 1: string}
     */
    private function buildTeacherMonthly($u, string $month, HolidayCalendar $cal, array $baseMeta): array
    {
        $mStart = Carbon::createFromFormat('Y-m-d', $month . '-01')->startOfMonth();
        $mEnd = $mStart->copy()->endOfMonth();
        $todayStr = today()->toDateString();
        $effectiveEnd = $mEnd->toDateString() > $todayStr ? Carbon::parse($todayStr) : $mEnd->copy();

        $canSeeHead = $u->hasAnyRole(['super_admin', 'principal']);
        $teachers = Teacher::attendanceTracked()
            ->with(['user.roles'])
            ->where('status', 'active')
            ->when(! $canSeeHead && $u->hasRole('head_teacher'), fn ($q) => $q->whereDoesntHave('user.roles', fn ($rq) => $rq->where('name', 'head_teacher')))
            ->orderBy('employee_no')
            ->get();

        $allRecs = Attendance::query()
            ->where('person_type', 'teacher')
            ->whereIn('person_id', $teachers->pluck('id'))
            ->whereBetween('attendance_date', [$mStart->toDateString(), $mEnd->toDateString()])
            ->get()
            ->groupBy('person_id');

        $allLeaves = TeacherLeave::query()
            ->whereIn('teacher_id', $teachers->pluck('id'))
            ->whereBetween('leave_date', [$mStart->toDateString(), $mEnd->toDateString()])
            ->get()
            ->groupBy('teacher_id');

        $workingDays = [];
        $cur = $mStart->copy();
        while ($cur->lte($effectiveEnd)) {
            $dStr = $cur->toDateString();
            if (! $cal->isHoliday($dStr)) {
                $workingDays[] = $dStr;
            }
            $cur->addDay();
        }
        $totalWorkingDays = count($workingDays);

        $rows = [];
        $sumAttended = 0;
        $sumAbsent = 0;
        $sl = 1;

        foreach ($teachers as $t) {
            $tRecs = ($allRecs->get($t->id) ?? collect())->keyBy(fn ($a) => $a->attendance_date->toDateString());
            $tLeaves = ($allLeaves->get($t->id) ?? collect())->keyBy(fn ($l) => $l->leave_date->toDateString());

            $present = 0;
            $late = 0;
            $absent = 0;
            $leave = 0;
            $incomplete = 0;

            foreach ($workingDays as $dStr) {
                $rec = $tRecs->get($dStr);
                if ($rec) {
                    if ($rec->status === 'present') {
                        $present++;
                    } elseif ($rec->status === 'late') {
                        $late++;
                    } elseif ($rec->status === 'incomplete_punch') {
                        $incomplete++;
                    } elseif ($rec->status === 'leave') {
                        $leave++;
                    } elseif ($rec->status === 'absent') {
                        $absent++;
                    } else {
                        $present++;
                    }
                } elseif ($tLeaves->has($dStr)) {
                    $leave++;
                } else {
                    $absent++;
                }
            }

            $attended = $present + $late + $incomplete;
            $pct = $totalWorkingDays > 0 ? (int) round(($attended / $totalWorkingDays) * 100) : 0;
            $sumAttended += $attended;
            $sumAbsent += $absent;

            $rows[] = [
                (string) $sl++,
                (string) $t->uid,
                (string) ($t->user->name ?? '-'),
                (string) ($t->designation ?: 'Teacher'),
                (string) $attended,
                (string) $present,
                (string) $late,
                (string) $incomplete,
                (string) $leave,
                (string) $absent,
                $pct . '%',
            ];
        }

        $doc = array_merge($baseMeta, [
            'title' => 'MONTHLY TEACHER & STAFF ATTENDANCE SUMMARY',
            'subtitle' => 'Month: ' . $mStart->format('F Y') . '   |   Working Days Elapsed: ' . $totalWorkingDays,
            'summary_items' => [
                'Total Staff: ' . $teachers->count(),
                'Working Days: ' . $totalWorkingDays,
                'Total Attended Days: ' . $sumAttended,
                'Total Absent Days: ' . $sumAbsent,
            ],
            'sections' => [[
                'heading' => 'Monthly Attendance Summary — ' . $mStart->format('F Y'),
                'columns' => [
                    ['label' => 'SL', 'width' => 24, 'align' => 'right'],
                    ['label' => 'ID', 'width' => 58],
                    ['label' => 'Name', 'width' => 136],
                    ['label' => 'Designation', 'width' => 86],
                    ['label' => 'Att.', 'width' => 34, 'align' => 'right'],
                    ['label' => 'OnTime', 'width' => 42, 'align' => 'right'],
                    ['label' => 'Late', 'width' => 34, 'align' => 'right'],
                    ['label' => 'Inc.', 'width' => 32, 'align' => 'right'],
                    ['label' => 'Leave', 'width' => 38, 'align' => 'right'],
                    ['label' => 'Abs.', 'width' => 34, 'align' => 'right'],
                    ['label' => 'Rate', 'width' => 40, 'align' => 'right'],
                ],
                'rows' => $rows,
            ]],
        ]);

        return [$doc, "Teacher-Attendance-Monthly-{$month}.pdf"];
    }

    /**
     * @param  array<string, mixed>  $baseMeta
     * @return array{0: array<string, mixed>, 1: string}
     */
    private function buildSingleTeacherMonthly($u, string $teacherUid, string $month, HolidayCalendar $cal, array $baseMeta): array
    {
        $teacher = Teacher::with(['user.roles', 'attendanceShift'])->where('uid', $teacherUid)->firstOrFail();
        $canSeeHead = $u->hasAnyRole(['super_admin', 'principal']);
        if (! $canSeeHead && $u->hasRole('head_teacher') && $teacher->user?->hasRole('head_teacher')) {
            abort(403, 'You cannot print the Headmaster attendance sheet.');
        }

        $mStart = Carbon::createFromFormat('Y-m-d', $month . '-01')->startOfMonth();
        $mEnd = $mStart->copy()->endOfMonth();
        $todayStr = today()->toDateString();
        $effectiveEnd = $mEnd->toDateString() > $todayStr ? Carbon::parse($todayStr) : $mEnd->copy();

        $recs = Attendance::query()
            ->where('person_type', 'teacher')
            ->where('person_id', $teacher->id)
            ->whereBetween('attendance_date', [$mStart->toDateString(), $mEnd->toDateString()])
            ->get()
            ->keyBy(fn ($a) => $a->attendance_date->toDateString());

        $leaves = TeacherLeave::query()
            ->where('teacher_id', $teacher->id)
            ->whereBetween('leave_date', [$mStart->toDateString(), $mEnd->toDateString()])
            ->get()
            ->keyBy(fn ($l) => $l->leave_date->toDateString());

        $rows = [];
        $counts = ['present' => 0, 'late' => 0, 'absent' => 0, 'leave' => 0, 'holiday' => 0, 'incomplete' => 0];

        $cur = $mStart->copy();
        while ($cur->lte($effectiveEnd)) {
            $dStr = $cur->toDateString();
            $rec = $recs->get($dStr);
            $hol = $cal->forDate($dStr);
            $lv = $leaves->get($dStr);

            if ($rec) {
                $status = $rec->status;
            } elseif ($lv) {
                $status = 'leave';
            } elseif ($hol) {
                $status = 'holiday';
            } else {
                $status = 'absent';
            }

            if ($status === 'present') {
                $counts['present']++;
            } elseif ($status === 'late') {
                $counts['late']++;
            } elseif ($status === 'leave') {
                $counts['leave']++;
            } elseif ($status === 'holiday') {
                $counts['holiday']++;
            } elseif ($status === 'incomplete_punch') {
                $counts['incomplete']++;
            } else {
                $counts['absent']++;
            }

            $detail = $hol['title'] ?? ($lv ? ('Leave: ' . ($lv->reason ?: $lv->leave_type)) : ($rec?->source ?: '-'));
            if ($rec && $rec->late_minutes > 0) {
                $detail = 'Late +' . $rec->late_minutes . 'm';
            }
            if ($rec && $rec->early_leave_minutes > 0) {
                $detail .= ($detail !== '-' ? ', ' : '') . 'Early -' . $rec->early_leave_minutes . 'm';
            }

            $rows[] = [
                $dStr,
                $cur->format('D'),
                ucfirst(str_replace('_', ' ', $status)),
                $rec?->check_in_at ? SchoolTime::fmt($rec->check_in_at) : '-',
                $rec?->check_out_at ? SchoolTime::fmt($rec->check_out_at) : '-',
                (string) $detail,
            ];
            $cur->addDay();
        }

        $attended = $counts['present'] + $counts['late'] + $counts['incomplete'];
        $doc = array_merge($baseMeta, [
            'title' => 'INDIVIDUAL TEACHER MONTHLY ATTENDANCE SHEET',
            'subtitle' => ($teacher->user->name ?? $teacher->uid) . ' (' . $teacher->uid . ')  |  ' . ($teacher->designation ?: 'Teacher') . '  |  ' . $mStart->format('F Y'),
            'summary_items' => [
                'Attended: ' . $attended,
                'On Time: ' . $counts['present'],
                'Late: ' . $counts['late'],
                'Absent: ' . $counts['absent'],
                'Leave: ' . $counts['leave'],
                'Holiday: ' . $counts['holiday'],
            ],
            'sections' => [[
                'heading' => 'Date-by-Date Attendance Log — ' . $mStart->format('F Y'),
                'columns' => [
                    ['label' => 'Date', 'width' => 76],
                    ['label' => 'Day', 'width' => 42],
                    ['label' => 'Status', 'width' => 86],
                    ['label' => 'Check-In', 'width' => 68, 'align' => 'right'],
                    ['label' => 'Check-Out', 'width' => 68, 'align' => 'right'],
                    ['label' => 'Remarks / Details', 'width' => 191],
                ],
                'rows' => $rows,
            ]],
        ]);

        $safeUid = preg_replace('/[^A-Za-z0-9\-_]/', '', $teacher->uid) ?: 'teacher';

        return [$doc, "Teacher-{$safeUid}-Attendance-{$month}.pdf"];
    }

    /**
     * @param  array<string, mixed>  $baseMeta
     * @return array{0: array<string, mixed>, 1: string}
     */
    private function buildStudentDaily(string $date, ?int $sectionId, AttendanceService $svc, HolidayCalendar $cal, array $baseMeta): array
    {
        $year = AcademicYear::current();
        $holiday = $cal->forDate($date);

        $sections = Section::with('schoolClass')
            ->when($sectionId !== null, fn ($q) => $q->whereKey($sectionId))
            ->get()
            ->sortBy(fn ($s) => [$s->schoolClass->numeric_level, $s->name])
            ->values();

        $pdfSections = [];
        $totStudents = 0;
        $totPresent = 0;
        $totLate = 0;
        $totAbsent = 0;

        foreach ($sections as $sec) {
            $secRows = $year ? $svc->sectionReport($sec->id, $year->id, $date) : [];
            if ($secRows === [] && $sectionId === null) {
                continue;
            }

            $sPresent = 0;
            $sLate = 0;
            $sAbsent = 0;
            $tableRows = [];

            foreach ($secRows as $row) {
                $st = $row['status'];
                if ($st === 'present') {
                    $sPresent++;
                } elseif ($st === 'late') {
                    $sLate++;
                } elseif ($st === 'absent') {
                    $sAbsent++;
                }

                $tableRows[] = [
                    (string) ($row['enrollment']->roll_no ?? '-'),
                    (string) $row['student']->uid,
                    (string) $row['student']->name,
                    ucfirst((string) $st),
                    $row['check_in'] ? SchoolTime::fmt($row['check_in']) : '-',
                    $row['check_out'] ? SchoolTime::fmt($row['check_out']) : '-',
                ];
            }

            $totStudents += count($secRows);
            $totPresent += $sPresent;
            $totLate += $sLate;
            $totAbsent += $sAbsent;

            $pdfSections[] = [
                'heading' => $sec->label(),
                'subheading' => 'Total: ' . count($secRows) . ' | Present: ' . $sPresent . ' | Late: ' . $sLate . ' | Absent: ' . $sAbsent,
                'columns' => [
                    ['label' => 'Roll', 'width' => 42, 'align' => 'right'],
                    ['label' => 'Student ID', 'width' => 76],
                    ['label' => 'Student Name', 'width' => 205],
                    ['label' => 'Status', 'width' => 74],
                    ['label' => 'In Time', 'width' => 67, 'align' => 'right'],
                    ['label' => 'Out Time', 'width' => 67, 'align' => 'right'],
                ],
                'rows' => $tableRows,
            ];
        }

        if ($pdfSections === []) {
            $pdfSections[] = [
                'heading' => 'Student Attendance',
                'columns' => [
                    ['label' => 'Roll', 'width' => 42, 'align' => 'right'],
                    ['label' => 'Student ID', 'width' => 76],
                    ['label' => 'Student Name', 'width' => 205],
                    ['label' => 'Status', 'width' => 74],
                    ['label' => 'In Time', 'width' => 67, 'align' => 'right'],
                    ['label' => 'Out Time', 'width' => 67, 'align' => 'right'],
                ],
                'rows' => [],
            ];
        }

        $scopeLabel = $sectionId !== null && $sections->isNotEmpty() ? $sections->first()->label() : 'All Classes & Sections';
        $summary = [
            'Total Students: ' . $totStudents,
            'Present: ' . $totPresent,
            'Late: ' . $totLate,
            'Absent: ' . $totAbsent,
        ];
        if ($holiday) {
            $summary[] = 'Holiday: ' . $holiday['title'];
        }

        $doc = array_merge($baseMeta, [
            'title' => 'DAILY STUDENT ATTENDANCE REPORT',
            'subtitle' => 'Date: ' . Carbon::parse($date)->format('d M Y (l)') . '   |   Scope: ' . $scopeLabel,
            'summary_items' => $summary,
            'sections' => $pdfSections,
        ]);

        return [$doc, "Student-Attendance-Daily-{$date}.pdf"];
    }

    /**
     * @param  array<string, mixed>  $baseMeta
     * @return array{0: array<string, mixed>, 1: string}
     */
    private function buildStudentMonthly(string $month, ?int $sectionId, HolidayCalendar $cal, array $baseMeta): array
    {
        $year = AcademicYear::current();
        $mStart = Carbon::createFromFormat('Y-m-d', $month . '-01')->startOfMonth();
        $mEnd = $mStart->copy()->endOfMonth();
        $todayStr = today()->toDateString();
        $effectiveEnd = $mEnd->toDateString() > $todayStr ? Carbon::parse($todayStr) : $mEnd->copy();

        $workingDays = [];
        $cur = $mStart->copy();
        while ($cur->lte($effectiveEnd)) {
            $dStr = $cur->toDateString();
            if (! $cal->isHoliday($dStr)) {
                $workingDays[] = $dStr;
            }
            $cur->addDay();
        }
        $totalWorkingDays = count($workingDays);

        $sections = Section::with('schoolClass')
            ->when($sectionId !== null, fn ($q) => $q->whereKey($sectionId))
            ->get()
            ->sortBy(fn ($s) => [$s->schoolClass->numeric_level, $s->name])
            ->values();

        $pdfSections = [];
        $totStudents = 0;

        foreach ($sections as $sec) {
            if (! $year) {
                continue;
            }
            $enrollments = Enrollment::with('student')
                ->where('academic_year_id', $year->id)
                ->where('section_id', $sec->id)
                ->whereHas('student', fn ($q) => $q->where('status', 'active'))
                ->orderBy('roll_no')
                ->get();

            if ($enrollments->isEmpty() && $sectionId === null) {
                continue;
            }

            $studentIds = $enrollments->pluck('student_id');
            $allRecs = Attendance::query()
                ->where('person_type', 'student')
                ->whereIn('person_id', $studentIds)
                ->whereBetween('attendance_date', [$mStart->toDateString(), $mEnd->toDateString()])
                ->get()
                ->groupBy('person_id');

            $tableRows = [];
            foreach ($enrollments as $enr) {
                $sRecs = ($allRecs->get($enr->student_id) ?? collect())->keyBy(fn ($a) => $a->attendance_date->toDateString());
                $present = 0;
                $late = 0;
                $absent = 0;

                foreach ($workingDays as $dStr) {
                    $rec = $sRecs->get($dStr);
                    if ($rec) {
                        if ($rec->status === 'late') {
                            $late++;
                        } elseif ($rec->status === 'absent') {
                            $absent++;
                        } else {
                            $present++;
                        }
                    } else {
                        $absent++;
                    }
                }

                $attended = $present + $late;
                $pct = $totalWorkingDays > 0 ? (int) round(($attended / $totalWorkingDays) * 100) : 0;

                $tableRows[] = [
                    (string) ($enr->roll_no ?? '-'),
                    (string) $enr->student->uid,
                    (string) $enr->student->name,
                    (string) $attended,
                    (string) $present,
                    (string) $late,
                    (string) $absent,
                    $pct . '%',
                ];
            }

            $totStudents += $enrollments->count();
            $pdfSections[] = [
                'heading' => $sec->label() . ' — ' . $mStart->format('F Y'),
                'subheading' => 'Students: ' . $enrollments->count() . ' | Working Days: ' . $totalWorkingDays,
                'columns' => [
                    ['label' => 'Roll', 'width' => 38, 'align' => 'right'],
                    ['label' => 'Student ID', 'width' => 72],
                    ['label' => 'Student Name', 'width' => 195],
                    ['label' => 'Attended', 'width' => 48, 'align' => 'right'],
                    ['label' => 'On Time', 'width' => 48, 'align' => 'right'],
                    ['label' => 'Late', 'width' => 42, 'align' => 'right'],
                    ['label' => 'Absent', 'width' => 44, 'align' => 'right'],
                    ['label' => 'Rate', 'width' => 44, 'align' => 'right'],
                ],
                'rows' => $tableRows,
            ];
        }

        if ($pdfSections === []) {
            $pdfSections[] = [
                'heading' => 'Monthly Student Attendance',
                'columns' => [
                    ['label' => 'Roll', 'width' => 38, 'align' => 'right'],
                    ['label' => 'Student ID', 'width' => 72],
                    ['label' => 'Student Name', 'width' => 195],
                    ['label' => 'Attended', 'width' => 48, 'align' => 'right'],
                    ['label' => 'On Time', 'width' => 48, 'align' => 'right'],
                    ['label' => 'Late', 'width' => 42, 'align' => 'right'],
                    ['label' => 'Absent', 'width' => 44, 'align' => 'right'],
                    ['label' => 'Rate', 'width' => 44, 'align' => 'right'],
                ],
                'rows' => [],
            ];
        }

        $scopeLabel = $sectionId !== null && $sections->isNotEmpty() ? $sections->first()->label() : 'All Classes & Sections';

        $doc = array_merge($baseMeta, [
            'title' => 'MONTHLY STUDENT ATTENDANCE SUMMARY',
            'subtitle' => 'Month: ' . $mStart->format('F Y') . '   |   Scope: ' . $scopeLabel . '   |   Working Days: ' . $totalWorkingDays,
            'summary_items' => [
                'Total Students: ' . $totStudents,
                'Working Days Elapsed: ' . $totalWorkingDays,
                'Academic Year: ' . ($year?->name ?? '-'),
            ],
            'sections' => $pdfSections,
        ]);

        return [$doc, "Student-Attendance-Monthly-{$month}.pdf"];
    }
}
