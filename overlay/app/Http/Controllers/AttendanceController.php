<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Enrollment;
use App\Models\SchoolHoliday;
use App\Models\Section;
use App\Models\Student;
use App\Models\Teacher;
use App\Services\Attendance\AttendanceService;
use App\Services\Attendance\HolidayCalendar;
use App\Support\SchoolTime;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AttendanceController extends Controller
{
    /** গেটের স্ক্যান পাতা (কিয়স্ক) */
    public function kiosk(HolidayCalendar $cal)
    {
        $today = today()->toDateString();
        $records = Attendance::query()->where('attendance_date', $today)->orderByDesc('updated_at')->get();

        $recent = $records->take(20)->map(function ($a) {
            if ($a->person_type === 'student') {
                $p = Student::with('documents')->find($a->person_id);
                $e = $p?->currentEnrollment();
                $photoDoc = $p?->photoDocument();

                return [
                    'name' => $p->name ?? '?',
                    'uid' => $p->uid ?? '',
                    'detail' => $e ? $e->label() . ' · ' . $e->academicYear->name : '-',
                    'photo_url' => $photoDoc ? route('students.documents.show', [$p->uid, $photoDoc->id]) : null,
                    'status' => $a->status,
                    'in' => SchoolTime::fmt($a->check_in_at),
                    'out' => $a->check_out_at ? SchoolTime::fmt($a->check_out_at) : null,
                    'type' => $a->person_type,
                ];
            }

            $p = Teacher::with(['user', 'documents'])->find($a->person_id);
            $photoDoc = $p?->photoDocument();

            return [
                'name' => $p->user->name ?? '?',
                'uid' => $p->uid ?? '',
                'detail' => $p->designation ?? 'Teacher',
                'photo_url' => $photoDoc ? route('teachers.documents.show', [$p->uid, $photoDoc->id]) : null,
                'status' => $a->status,
                'in' => SchoolTime::fmt($a->check_in_at),
                'out' => $a->check_out_at ? SchoolTime::fmt($a->check_out_at) : null,
                'type' => $a->person_type,
            ];
        });

        $holiday = $cal->forDate($today);
        $activeStudents = Student::where('status', 'active')->count();
        $activeTeachers = Teacher::attendanceTracked()->where('status', 'active')->count();
        $studentPresent = $records->where('person_type', 'student')->count();
        $teacherPresent = $records->where('person_type', 'teacher')->count();
        $checkedOut = $records->whereNotNull('check_out_at')->count();

        $u = request()->user();
        $scopeNote = 'All teachers and students';
        if ($u && ! $u->hasAnyRole(['super_admin', 'principal', 'head_teacher', 'attendance_scanner'])) {
            $teacher = $u->teacher;
            if (! $teacher) {
                $scopeNote = 'No Class Teacher section assigned — contact Principal or Headmaster';
            } elseif ($teacher->can_take_all_attendance) {
                $scopeNote = 'Delegated permission: students across all classes (teachers excluded)';
            } else {
                $headed = $teacher->sectionsHeaded()->with('schoolClass')->get()->map->label()->implode(', ');
                $scopeNote = $headed !== ''
                    ? 'Class Teacher scope: ' . $headed . ' (students only)'
                    : 'Not a Class Teacher — ask Principal or Headmaster for attendance permission';
            }
        }

        return view('attendance.kiosk', [
            'recent' => $recent,
            'count' => $records->count(),
            'holiday' => $holiday,
            'todayDate' => $today,
            'scopeNote' => $scopeNote,
            'summary' => [
                'students_total' => $activeStudents,
                'students_present' => $studentPresent,
                'students_absent' => $holiday ? 0 : max(0, $activeStudents - $studentPresent),
                'teachers_total' => $activeTeachers,
                'teachers_present' => $teacherPresent,
                'teachers_absent' => $holiday ? 0 : max(0, $activeTeachers - $teacherPresent),
                'checked_out' => $checkedOut,
            ],
        ]);
    }

    public function scan(Request $r, AttendanceService $svc)
    {
        $res = $svc->scan((string) $r->input('uid', ''), $r->user()->id);

        return redirect()->route('attendance.kiosk')->with('scan', $res);
    }

    public function report(Request $r, AttendanceService $svc, HolidayCalendar $cal)
    {
        $u = $r->user();
        $year = AcademicYear::current();
        $all = Section::with('schoolClass', 'classTeacher')->get()->sortBy(fn ($s) => [$s->schoolClass->numeric_level, $s->name])->values();
        $canSeeAll = $u->hasAnyRole(['super_admin', 'principal', 'head_teacher']);
        $sections = ($canSeeAll || $u->teacher?->can_take_all_attendance)
            ? $all
            : $all->where('class_teacher_id', $u->teacher?->id ?? 0)->values();

        if (! $canSeeAll && $sections->isEmpty()) {
            return redirect()->route('attendance.mine');
        }
        $date = $r->query('date', today()->toDateString());
        $holiday = $cal->forDate($date);
        $section = $sections->firstWhere('id', (int) $r->query('section_id')) ?? $sections->first();
        $rows = $section && $year ? $svc->sectionReport($section->id, $year->id, $date) : [];

        $teachers = collect();
        if ($canSeeAll) {
            $canSeeHead = $u->hasAnyRole(['super_admin', 'principal']);
            $teacherModels = Teacher::attendanceTracked()->with(['user.roles', 'attendanceShift'])
                ->where('status', 'active')
                ->when(! $canSeeHead, fn ($q) => $q->whereDoesntHave('user.roles', fn ($rq) => $rq->where('name', 'head_teacher')))
                ->get();

            $teacherRecs = Attendance::with('shift')
                ->where('person_type', 'teacher')
                ->whereDate('attendance_date', $date)
                ->whereIn('person_id', $teacherModels->pluck('id'))
                ->get()
                ->keyBy('person_id');

            $teachers = $teacherModels->map(fn ($t) => [
                'teacher' => $t,
                'rec' => $teacherRecs->get($t->id),
            ]);
        }

        $canMarkSection = $section && (
            $u->hasAnyRole(['super_admin', 'principal', 'head_teacher'])
            || ($u->teacher && ($u->teacher->can_take_all_attendance || (int) $section->class_teacher_id === (int) $u->teacher->id))
        );

        return view('attendance.report', compact('sections', 'section', 'date', 'rows', 'teachers', 'holiday', 'canMarkSection'));
    }

    /**
     * প্রত্যেক শিক্ষক ও স্টাফের নিজস্ব উপস্থিতির হিস্ট্রি (অন্য কোনো শিক্ষকের তথ্য এখানে কখনোই দেখানো হয় না)।
     */
    public function myAttendance(Request $r, HolidayCalendar $cal)
    {
        $u = $r->user();
        $myTeacher = $u?->teacher;

        $month = trim((string) $r->query('month', today()->format('Y-m')));
        if (! preg_match('/^\d{4}-\d{2}$/', $month)) {
            $month = today()->format('Y-m');
        }

        try {
            $monthStart = \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $month . '-01')->startOfMonth();
        } catch (\Throwable) {
            $monthStart = today()->startOfMonth();
            $month = $monthStart->format('Y-m');
        }
        $monthEnd = $monthStart->copy()->endOfMonth();
        $todayStr = today()->toDateString();

        if (! $myTeacher) {
            return view('attendance.mine', [
                'myTeacher' => null,
                'month' => $month,
                'monthLabel' => $monthStart->format('F Y'),
                'stats' => null,
                'days' => [],
            ]);
        }

        $joinedStr = $myTeacher->joined_on?->toDateString();

        $records = Attendance::query()
            ->where('person_type', 'teacher')
            ->where('person_id', $myTeacher->id)
            ->whereBetween('attendance_date', [$monthStart->toDateString(), $monthEnd->toDateString()])
            ->get()
            ->keyBy(fn ($a) => $a->attendance_date->toDateString());

        $presentCount = 0;
        $lateCount = 0;
        $absentCount = 0;
        $holidayCount = 0;
        $days = [];

        $cursor = $monthStart->copy();
        while ($cursor->lte($monthEnd)) {
            $dStr = $cursor->toDateString();
            $rec = $records->get($dStr);
            $hol = $cal->forDate($dStr);

            $duration = null;
            if ($rec?->check_in_at && $rec?->check_out_at && $rec->check_out_at->gt($rec->check_in_at)) {
                $mins = (int) $rec->check_in_at->diffInMinutes($rec->check_out_at);
                $duration = intdiv($mins, 60) . 'h ' . ($mins % 60) . 'm';
            }

            if ($rec) {
                $status = $rec->status;
                if ($status === 'late') {
                    $lateCount++;
                } else {
                    $presentCount++;
                }
            } elseif ($dStr > $todayStr) {
                $status = 'upcoming';
            } elseif ($hol) {
                $status = 'holiday';
                $holidayCount++;
            } elseif ($joinedStr && $dStr < $joinedStr) {
                $status = 'before_joining';
            } else {
                $status = 'absent';
                $absentCount++;
            }

            $days[] = [
                'date' => $dStr,
                'day_name' => $cursor->format('l'),
                'is_today' => $dStr === $todayStr,
                'status' => $status,
                'holiday_title' => $hol['title'] ?? null,
                'check_in' => $rec?->check_in_at ? SchoolTime::fmt($rec->check_in_at) : null,
                'check_out' => $rec?->check_out_at ? SchoolTime::fmt($rec->check_out_at) : null,
                'duration' => $duration,
                'source' => $rec?->source,
            ];

            $cursor->addDay();
        }

        // Order most recent elapsed/today dates first, or chronological — reverse up to today is super easy to read,
        // while keeping full month in descending date order (latest day at top)
        $days = array_reverse($days);

        return view('attendance.mine', [
            'myTeacher' => $myTeacher,
            'month' => $month,
            'monthLabel' => $monthStart->format('F Y'),
            'stats' => [
                'present' => $presentCount,
                'late' => $lateCount,
                'attended' => $presentCount + $lateCount,
                'absent' => $absentCount,
                'holidays' => $holidayCount,
            ],
            'days' => $days,
        ]);
    }

    public function markStudent(Request $r, AttendanceService $svc)
    {
        $u = $r->user();
        abort_unless($u && ($u->can('attendance.scan') || $u->can('attendance.view')), 403);

        $v = $r->validate([
            'student_id' => 'required|integer',
            'date' => 'required|date',
        ]);

        $student = Student::findOrFail($v['student_id']);
        $deny = $svc->authorizationError($u, 'student', $student);
        abort_if($deny !== null, 403, $deny);

        $msg = $svc->manualMark('student', $student->id, $v['date'], $u->id);

        return back()->with('status', $msg);
    }

    /**
     * Visual Attendance System:
     * Only Super Admin, Principal, and Headmaster (head_teacher) may access.
     * Principal/Super Admin see Headmaster + all Teachers + Students;
     * Headmaster sees supervised Teachers (excluding Headmaster) + Students.
     */
    public function visual(Request $r, AttendanceService $svc, HolidayCalendar $cal)
    {
        $u = $r->user();
        abort_unless($u && $u->hasAnyRole(['super_admin', 'principal', 'head_teacher']), 403);

        $date = $r->query('date', today()->toDateString());
        $holiday = $cal->forDate($date);
        $fallback = $holiday ? 'holiday' : 'absent';
        $canSeeHeadmaster = $u->hasAnyRole(['super_admin', 'principal']);

        $teacherModels = Teacher::attendanceTracked()->with(['user.roles', 'sectionsHeaded.schoolClass'])
            ->where('status', 'active')
            ->when(! $canSeeHeadmaster, fn ($q) => $q->whereDoesntHave('user.roles', fn ($rq) => $rq->where('name', 'head_teacher')))
            ->get()
            ->sortByDesc(fn ($t) => (int) ($t->user?->hasRole('head_teacher') ?? false))
            ->values();

        $teacherRecs = Attendance::query()
            ->where('person_type', 'teacher')
            ->where('attendance_date', $date)
            ->whereIn('person_id', $teacherModels->pluck('id'))
            ->get()
            ->keyBy('person_id');

        $teacherRows = $teacherModels->map(function ($t) use ($teacherRecs, $fallback) {
            $rec = $teacherRecs->get($t->id);
            $status = $rec ? $rec->status : $fallback;

            return [
                'teacher' => $t,
                'is_head' => (bool) ($t->user?->hasRole('head_teacher') ?? false),
                'status' => $status,
                'is_present' => in_array($status, ['present', 'late'], true),
                'check_in' => $rec?->check_in_at ? SchoolTime::fmt($rec->check_in_at) : null,
                'check_out' => $rec?->check_out_at ? SchoolTime::fmt($rec->check_out_at) : null,
                'source' => $rec?->source,
            ];
        });

        $teacherStats = [
            'total' => $teacherRows->count(),
            'present' => $teacherRows->where('is_present', true)->count(),
            'absent' => $teacherRows->where('status', 'absent')->count(),
            'holiday' => $teacherRows->where('status', 'holiday')->count(),
        ];

        $year = AcademicYear::current();
        $sections = Section::with(['schoolClass', 'classTeacher.user'])
            ->get()
            ->sortBy(fn ($s) => [$s->schoolClass->numeric_level, $s->name])
            ->values();

        $classCards = collect();
        $selectedSection = $sections->firstWhere('id', (int) $r->query('section_id')) ?? $sections->first();
        $studentRows = [];

        if ($year) {
            $enrolledBySection = Enrollment::query()
                ->where('academic_year_id', $year->id)
                ->whereHas('student', fn ($q) => $q->where('status', 'active'))
                ->selectRaw('section_id, COUNT(*) as total')
                ->groupBy('section_id')
                ->pluck('total', 'section_id');

            $attBySection = DB::table('attendances')
                ->join('enrollments', function ($j) use ($year) {
                    $j->on('enrollments.student_id', '=', 'attendances.person_id')
                        ->where('enrollments.academic_year_id', '=', $year->id);
                })
                ->join('students', 'students.id', '=', 'enrollments.student_id')
                ->where('students.status', 'active')
                ->where('attendances.person_type', 'student')
                ->where('attendances.attendance_date', $date)
                ->selectRaw('enrollments.section_id, attendances.status, COUNT(*) as c')
                ->groupBy('enrollments.section_id', 'attendances.status')
                ->get();

            $attMap = [];
            foreach ($attBySection as $row) {
                $attMap[$row->section_id][$row->status] = (int) $row->c;
            }

            $classCards = $sections->map(function ($sec) use ($enrolledBySection, $attMap, $holiday) {
                $total = (int) ($enrolledBySection[$sec->id] ?? 0);
                $onTime = (int) ($attMap[$sec->id]['present'] ?? 0);
                $late = (int) ($attMap[$sec->id]['late'] ?? 0);
                $present = $onTime + $late;
                $absent = $holiday ? 0 : max(0, $total - $present);

                return [
                    'section' => $sec,
                    'label' => $sec->label(),
                    'class_teacher' => $sec->classTeacher?->user?->name,
                    'total' => $total,
                    'present' => $present,
                    'late' => $late,
                    'absent' => $absent,
                    'holiday' => $holiday ? max(0, $total - $present) : 0,
                    'pct' => $total > 0 ? (int) round(($present / $total) * 100) : 0,
                ];
            })->filter(fn ($c) => $c['total'] > 0)->values();

            $selectedSection = $sections->firstWhere('id', (int) $r->query('section_id'))
                ?? ($classCards->first()['section'] ?? null)
                ?? $sections->first();

            if ($selectedSection) {
                $studentRows = $svc->sectionReport($selectedSection->id, $year->id, $date);
            }
        }

        $studentStats = [
            'total' => $classCards->sum('total'),
            'present' => $classCards->sum('present'),
            'absent' => $classCards->sum('absent'),
            'holiday' => $classCards->sum('holiday'),
        ];

        return view('attendance.visual', [
            'date' => $date,
            'holiday' => $holiday,
            'canSeeHeadmaster' => $canSeeHeadmaster,
            'teacherRows' => $teacherRows,
            'teacherStats' => $teacherStats,
            'classCards' => $classCards,
            'studentStats' => $studentStats,
            'selectedSection' => $selectedSection,
            'studentRows' => $studentRows,
            'weeklyDays' => $cal->weeklyDays(),
            'weekdays' => HolidayCalendar::WEEKDAYS,
            'customHolidays' => SchoolHoliday::query()->orderByDesc('holiday_date')->limit(20)->get(),
        ]);
    }

    public function markVisual(Request $r, AttendanceService $svc)
    {
        $u = $r->user();
        abort_unless($u && $u->hasAnyRole(['super_admin', 'principal', 'head_teacher']), 403);

        $v = $r->validate([
            'person_type' => 'required|in:student,teacher',
            'person_id' => 'required|integer',
            'date' => 'required|date',
        ]);

        if ($v['person_type'] === 'teacher') {
            $target = Teacher::with('user.roles')->findOrFail($v['person_id']);
            if ($target->user?->hasRole('head_teacher') && ! $u->hasAnyRole(['super_admin', 'principal'])) {
                abort(403);
            }
        } else {
            Student::findOrFail($v['person_id']);
        }

        $msg = $svc->manualMark($v['person_type'], (int) $v['person_id'], $v['date'], $u->id);

        return back()->with('status', $msg);
    }

    public function updateWeeklyHolidays(Request $r, HolidayCalendar $cal)
    {
        $u = $r->user();
        abort_unless($u && $u->hasAnyRole(['super_admin', 'principal', 'head_teacher']), 403);

        $v = $r->validate([
            'days' => 'nullable|array',
            'days.*' => 'string|in:' . implode(',', array_keys(HolidayCalendar::WEEKDAYS)),
        ]);

        $cal->setWeeklyDays($v['days'] ?? []);

        return back()->with('status', 'Weekly holidays updated.');
    }

    public function storeHoliday(Request $r)
    {
        $u = $r->user();
        abort_unless($u && $u->hasAnyRole(['super_admin', 'principal', 'head_teacher']), 403);

        $v = $r->validate([
            'holiday_date' => 'required|date',
            'title' => 'required|string|max:120',
        ]);

        SchoolHoliday::updateOrCreate(
            ['holiday_date' => $v['holiday_date']],
            ['title' => $v['title'], 'type' => 'custom', 'created_by' => $u->id]
        );

        return back()->with('status', "Holiday saved for {$v['holiday_date']}.");
    }

    public function destroyHoliday(Request $r, SchoolHoliday $holiday)
    {
        $u = $r->user();
        abort_unless($u && $u->hasAnyRole(['super_admin', 'principal', 'head_teacher']), 403);

        $holiday->delete();

        return back()->with('status', 'Holiday removed.');
    }

    public function updateRecord(Request $r, Attendance $attendance)
    {
        abort_unless($r->user()?->hasRole('super_admin'), 403, 'Only Super Admin can edit attendance records.');

        foreach (['check_in_time', 'check_out_time'] as $tk) {
            if ($r->filled($tk)) {
                $parsed = SchoolTime::to24h((string) $r->input($tk));
                if ($parsed !== null) {
                    $r->merge([$tk => $parsed]);
                }
            }
        }

        $v = $r->validate([
            'status' => ['required', 'in:auto,present,late'],
            'check_in_time' => ['required', 'regex:/^\d{2}:\d{2}$/'],
            'check_out_time' => ['nullable', 'regex:/^\d{2}:\d{2}$/'],
            'clear_check_out' => ['nullable', 'boolean'],
        ]);

        $date = $attendance->attendance_date->toDateString();
        $before = [
            'status' => $attendance->status,
            'check_in_at' => $attendance->check_in_at?->format('Y-m-d H:i:s'),
            'check_out_at' => $attendance->check_out_at?->format('Y-m-d H:i:s'),
        ];

        $checkInAt = $date . ' ' . $v['check_in_time'] . ':00';
        $checkOutAt = ($r->boolean('clear_check_out') || empty($v['check_out_time']))
            ? null
            : ($date . ' ' . $v['check_out_time'] . ':00');

        $resolvedStatus = $v['status'];
        if ($resolvedStatus === 'auto') {
            $tz = new \DateTimeZone(SchoolTime::timezone());
            $decided = AttendanceService::resolver()->decide(null, new \DateTimeImmutable($checkInAt, $tz));
            $resolvedStatus = $decided['status'] ?? 'present';
        }

        $attendance->update([
            'status' => $resolvedStatus,
            'check_in_at' => $checkInAt,
            'check_out_at' => $checkOutAt,
            'is_manual_override' => true,
        ]);

        AuditLog::record('attendance.updated', $attendance, $before, [
            'status' => $attendance->status,
            'check_in_at' => $checkInAt,
            'check_out_at' => $checkOutAt,
        ], $r->user()->id);

        return back()->with('status', 'Attendance record updated.');
    }

    public function destroyRecord(Request $r, Attendance $attendance)
    {
        abort_unless($r->user()?->hasRole('super_admin'), 403, 'Only Super Admin can delete attendance records.');

        $before = [
            'person_type' => $attendance->person_type,
            'person_id' => $attendance->person_id,
            'attendance_date' => $attendance->attendance_date?->toDateString(),
            'status' => $attendance->status,
            'check_in_at' => $attendance->check_in_at?->format('Y-m-d H:i:s'),
            'check_out_at' => $attendance->check_out_at?->format('Y-m-d H:i:s'),
        ];

        AuditLog::record('attendance.deleted', $attendance, $before, null, $r->user()->id);
        $attendance->delete();

        return back()->with('status', 'Attendance record deleted.');
    }

    /**
     * Monthly Teacher & Staff Attendance Summary for Super Admin, Principal, and Headmaster.
     */
    public function monthlyTeachers(Request $r, HolidayCalendar $cal)
    {
        $u = $r->user();
        abort_unless($u && $u->hasAnyRole(['super_admin', 'principal', 'head_teacher']), 403);

        $month = trim((string) $r->query('month', today()->format('Y-m')));
        if (! preg_match('/^\d{4}-\d{2}$/', $month)) {
            $month = today()->format('Y-m');
        }

        $mStart = \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $month . '-01')->startOfMonth();
        $mEnd = $mStart->copy()->endOfMonth();
        $todayStr = today()->toDateString();
        $effectiveEnd = $mEnd->toDateString() > $todayStr ? \Illuminate\Support\Carbon::parse($todayStr) : $mEnd->copy();

        $canSeeHead = $u->hasAnyRole(['super_admin', 'principal']);
        $teachers = Teacher::attendanceTracked()
            ->with(['user.roles', 'attendanceShift'])
            ->where('status', 'active')
            ->when(! $canSeeHead, fn ($q) => $q->whereDoesntHave('user.roles', fn ($rq) => $rq->where('name', 'head_teacher')))
            ->orderBy('employee_no')
            ->get();

        $allRecs = Attendance::query()
            ->where('person_type', 'teacher')
            ->whereIn('person_id', $teachers->pluck('id'))
            ->whereBetween('attendance_date', [$mStart->toDateString(), $mEnd->toDateString()])
            ->get()
            ->groupBy('person_id');

        $allLeaves = \App\Models\TeacherLeave::query()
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

            $rows[] = [
                'teacher' => $t,
                'present' => $present,
                'late' => $late,
                'incomplete' => $incomplete,
                'leave' => $leave,
                'absent' => $absent,
                'attended' => $attended,
                'pct' => $pct,
            ];
        }

        return view('attendance.teachers-monthly', [
            'month' => $month,
            'monthLabel' => $mStart->format('F Y'),
            'totalWorkingDays' => $totalWorkingDays,
            'rows' => $rows,
        ]);
    }
}
