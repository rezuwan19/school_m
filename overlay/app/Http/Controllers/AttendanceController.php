<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\Attendance;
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
        $activeTeachers = Teacher::where('status', 'active')->count();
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
        $sections = $canSeeAll ? $all : $all->where('class_teacher_id', $u->teacher?->id ?? 0)->values();
        $date = $r->query('date', today()->toDateString());
        $holiday = $cal->forDate($date);
        $section = $sections->firstWhere('id', (int) $r->query('section_id')) ?? $sections->first();
        $rows = $section && $year ? $svc->sectionReport($section->id, $year->id, $date) : [];

        $teachers = collect();
        if ($canSeeAll) {
            $canSeeHead = $u->hasAnyRole(['super_admin', 'principal']);
            $teacherModels = Teacher::with('user.roles')
                ->where('status', 'active')
                ->when(! $canSeeHead, fn ($q) => $q->whereDoesntHave('user.roles', fn ($rq) => $rq->where('name', 'head_teacher')))
                ->get();

            $teacherRecs = Attendance::where('person_type', 'teacher')
                ->where('attendance_date', $date)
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

        $teacherModels = Teacher::with(['user.roles', 'sectionsHeaded.schoolClass'])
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
}
