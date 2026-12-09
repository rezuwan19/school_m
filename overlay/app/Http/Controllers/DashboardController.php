<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\Enrollment;
use App\Models\FeePayment;
use App\Models\Section;
use App\Models\Student;
use App\Models\Teacher;
use App\Services\Attendance\HolidayCalendar;
use App\Services\Fees\FeeReports;
use App\Services\Staff\StaffRoleService;
use App\Support\SchoolTime;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function __invoke(Request $request, FeeReports $reports, HolidayCalendar $cal)
    {
        $today = today();
        $todayStr = $today->toDateString();
        $todayHoliday = $cal->forDate($todayStr);
        $monthStart = $today->copy()->startOfMonth()->toDateString() . ' 00:00:00';
        $monthEnd = $today->copy()->endOfMonth()->toDateString() . ' 23:59:59';
        $user = $request->user();

        if ($user && $user->hasRole('attendance_scanner') && $user->can('attendance.scan') && $user->getAllPermissions()->pluck('name')->all() === ['attendance.scan']) {
            return redirect()->route('attendance.kiosk');
        }

        $activeStudents = Student::where('status', 'active')->count();
        $activeTeachers = Teacher::attendanceTracked()->where('status', 'active')->count();

        $todayAtt = Attendance::where('person_type', 'student')
            ->where('attendance_date', $todayStr)
            ->selectRaw("status, COUNT(*) as c")
            ->groupBy('status')
            ->pluck('c', 'status');

        $onTimeToday = (int) ($todayAtt['present'] ?? 0);
        $lateToday = (int) ($todayAtt['late'] ?? 0);
        $presentToday = $onTimeToday + $lateToday;
        $absentToday = $todayHoliday ? 0 : max(0, $activeStudents - $presentToday);

        $canSeeFees = $user && ($user->can('fees.collect') || $user->can('fees.invoice'));
        $collectedToday = 0.0;
        $feeStats = null;
        $todayPayments = collect();

        if ($canSeeFees) {
            $collectedToday = (float) FeePayment::whereDate('paid_at', $todayStr)->sum('amount');
            $paymentsTodayCount = FeePayment::whereDate('paid_at', $todayStr)->count();

            $monthQuery = FeePayment::whereBetween('paid_at', [$monthStart, $monthEnd]);
            $collectedMonth = (float) (clone $monthQuery)->sum('amount');
            $paymentsMonthCount = (clone $monthQuery)->count();

            $collectedTotal = (float) FeePayment::sum('amount');
            $paymentsTotalCount = FeePayment::count();

            $year = AcademicYear::current();
            $dues = $reports->dues($year?->id);

            $feeStats = [
                'today_amount' => $collectedToday,
                'today_count' => $paymentsTodayCount,
                'month_amount' => $collectedMonth,
                'month_count' => $paymentsMonthCount,
                'month_label' => $today->format('F Y'),
                'total_amount' => $collectedTotal,
                'total_count' => $paymentsTotalCount,
                'due_amount' => $dues['total_due'],
                'overdue_amount' => $dues['overdue_due'],
                'due_students' => $dues['students'],
            ];

            $todayPayments = FeePayment::with(['invoice.enrollment.student', 'receiver'])
                ->whereDate('paid_at', $todayStr)
                ->orderByDesc('paid_at')
                ->orderByDesc('id')
                ->limit(8)
                ->get();
        }

        $isLeadership = $user && $user->hasAnyRole(['super_admin', 'principal', 'head_teacher']);
        $showSchoolOverview = $user && ($isLeadership || $user->hasRole('accountant'));

        $classAttendance = collect();
        if ($user && ($isLeadership || ($user->can('attendance.view') && $user->teacher))) {
            $year = AcademicYear::current();
            if ($year) {
                $allSections = Section::with(['schoolClass', 'classTeacher.user'])
                    ->get()
                    ->sortBy(fn ($s) => [$s->schoolClass->numeric_level, $s->name])
                    ->values();

                $sections = ($isLeadership || $user->teacher?->can_take_all_attendance)
                    ? $allSections
                    : $allSections->where('class_teacher_id', $user->teacher->id)->values();

                if ($sections->isNotEmpty()) {
                    $enrolledBySection = Enrollment::query()
                        ->where('academic_year_id', $year->id)
                        ->whereIn('section_id', $sections->pluck('id'))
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
                        ->whereIn('enrollments.section_id', $sections->pluck('id'))
                        ->where('attendances.person_type', 'student')
                        ->where('attendances.attendance_date', $todayStr)
                        ->selectRaw('enrollments.section_id, attendances.status, COUNT(*) as c')
                        ->groupBy('enrollments.section_id', 'attendances.status')
                        ->get();

                    $attMap = [];
                    foreach ($attBySection as $row) {
                        $attMap[$row->section_id][$row->status] = (int) $row->c;
                    }

                    $classAttendance = $sections->map(function ($sec) use ($enrolledBySection, $attMap, $todayHoliday) {
                        $total = (int) ($enrolledBySection[$sec->id] ?? 0);
                        $present = (int) ($attMap[$sec->id]['present'] ?? 0);
                        $late = (int) ($attMap[$sec->id]['late'] ?? 0);
                        $absent = $todayHoliday ? 0 : max(0, $total - $present - $late);

                        return [
                            'section' => $sec,
                            'label' => $sec->label(),
                            'class_teacher' => $sec->classTeacher?->user?->name,
                            'total' => $total,
                            'present' => $present,
                            'late' => $late,
                            'absent' => $absent,
                        ];
                    })->filter(fn ($row) => $row['total'] > 0)->values();
                }
            }
        }

        $teacherHierarchy = null;
        if ($user && $user->can('teachers.manage')) {
            $year = AcademicYear::current();
            $teacherHierarchy = [
                'active' => $activeTeachers,
                'head' => Teacher::where('status', 'active')->whereHas('user.roles', fn ($q) => $q->where('name', 'head_teacher'))->count(),
                'class_teachers' => Teacher::where('status', 'active')->whereHas('sectionsHeaded')->count(),
                'subject_teachers' => $year
                    ? DB::table('class_subject_teacher')
                        ->join('teachers', 'teachers.id', '=', 'class_subject_teacher.teacher_id')
                        ->where('class_subject_teacher.academic_year_id', $year->id)
                        ->where('teachers.status', 'active')
                        ->distinct('teacher_id')
                        ->count('teacher_id')
                    : 0,
            ];
        }

        $teacherAttendance = collect();
        $teacherAttStats = null;
        if ($isLeadership) {
            $roleSvc = app(StaffRoleService::class);
            $canSeeHead = $user->hasAnyRole(['super_admin', 'principal']);
            $staffModels = Teacher::attendanceTracked()->with('user.roles')
                ->where('status', 'active')
                ->whereDoesntHave('user.roles', fn ($rq) => $rq->whereIn('name', StaffRoleService::EXCLUDED_FROM_STAFF))
                ->when(! $canSeeHead, fn ($q) => $q->whereDoesntHave('user.roles', fn ($rq) => $rq->where('name', 'head_teacher')))
                ->orderBy('id')
                ->get();

            $teacherRecs = Attendance::query()
                ->where('person_type', 'teacher')
                ->where('attendance_date', $todayStr)
                ->get()
                ->keyBy('person_id');

            $fallback = $todayHoliday ? 'holiday' : 'absent';
            $teacherAttendance = $staffModels->map(function ($t) use ($teacherRecs, $fallback, $roleSvc) {
                $rec = $teacherRecs->get($t->id);
                $status = $rec ? $rec->status : $fallback;

                return [
                    'teacher' => $t,
                    'role' => $roleSvc->roleLabel($t->primaryRoleName()),
                    'status' => $status,
                    'is_present' => in_array($status, ['present', 'late'], true),
                    'check_in' => $rec?->check_in_at ? SchoolTime::fmt($rec->check_in_at) : null,
                    'check_out' => $rec?->check_out_at ? SchoolTime::fmt($rec->check_out_at) : null,
                ];
            });

            $teacherAttStats = [
                'total' => $teacherAttendance->count(),
                'present' => $teacherAttendance->where('status', 'present')->count(),
                'late' => $teacherAttendance->where('status', 'late')->count(),
                'attended' => $teacherAttendance->where('is_present', true)->count(),
                'absent' => $todayHoliday ? 0 : $teacherAttendance->where('status', 'absent')->count(),
            ];
        }

        // Personal "My Attendance" summary for any logged-in Teacher / Staff member
        $myAttendance = null;
        $myStaff = $user?->teacher;
        if ($myStaff) {
            $mStart = $today->copy()->startOfMonth();
            $joinedStr = $myStaff->joined_on?->toDateString();

            $monthRecs = Attendance::query()
                ->where('person_type', 'teacher')
                ->where('person_id', $myStaff->id)
                ->whereBetween('attendance_date', [$mStart->toDateString(), $todayStr])
                ->get()
                ->keyBy(fn ($a) => $a->attendance_date->toDateString());

            $todayRec = $monthRecs->get($todayStr);
            $todayMyStatus = $todayRec ? $todayRec->status : ($todayHoliday ? 'holiday' : 'absent');

            $mPresent = 0;
            $mLate = 0;
            $mAbsent = 0;
            $cursor = $mStart->copy();
            while ($cursor->lte($today)) {
                $dStr = $cursor->toDateString();
                $r = $monthRecs->get($dStr);
                if ($r) {
                    if ($r->status === 'late') {
                        $mLate++;
                    } else {
                        $mPresent++;
                    }
                } elseif (! $cal->forDate($dStr) && (! $joinedStr || $dStr >= $joinedStr)) {
                    $mAbsent++;
                }
                $cursor->addDay();
            }

            $recentStart = $today->copy()->subDays(9);
            $recentRecs = Attendance::query()
                ->where('person_type', 'teacher')
                ->where('person_id', $myStaff->id)
                ->whereBetween('attendance_date', [$recentStart->toDateString(), $todayStr])
                ->get()
                ->keyBy(fn ($a) => $a->attendance_date->toDateString());

            $recentDays = [];
            for ($i = 0; $i < 10; $i++) {
                $d = $today->copy()->subDays($i);
                $dStr = $d->toDateString();
                if ($joinedStr && $dStr < $joinedStr) {
                    continue;
                }
                $r = $recentRecs->get($dStr);
                $hol = $cal->forDate($dStr);
                $st = $r ? $r->status : ($hol ? 'holiday' : 'absent');
                $recentDays[] = [
                    'date' => $dStr,
                    'day' => $d->format('l'),
                    'status' => $st,
                    'holiday_title' => $hol['title'] ?? null,
                    'check_in' => $r?->check_in_at ? SchoolTime::fmt($r->check_in_at) : null,
                    'check_out' => $r?->check_out_at ? SchoolTime::fmt($r->check_out_at) : null,
                ];
            }

            $myAttendance = [
                'month_label' => $today->format('F Y'),
                'today_status' => $todayMyStatus,
                'today_in' => $todayRec?->check_in_at ? SchoolTime::fmt($todayRec->check_in_at) : null,
                'today_out' => $todayRec?->check_out_at ? SchoolTime::fmt($todayRec->check_out_at) : null,
                'month_present' => $mPresent,
                'month_late' => $mLate,
                'month_attended' => $mPresent + $mLate,
                'month_absent' => $mAbsent,
                'recent_days' => $recentDays,
            ];
        }

        return view('dashboard', [
            'students' => $activeStudents,
            'teachers' => $activeTeachers,
            'presentToday' => $presentToday,
            'onTimeToday' => $onTimeToday,
            'lateToday' => $lateToday,
            'absentToday' => $absentToday,
            'collectedToday' => $collectedToday,
            'canSeeFees' => $canSeeFees,
            'feeStats' => $feeStats,
            'todayPayments' => $todayPayments,
            'classAttendance' => $classAttendance,
            'teacherHierarchy' => $teacherHierarchy,
            'teacherAttendance' => $teacherAttendance,
            'teacherAttStats' => $teacherAttStats,
            'isLeadership' => $isLeadership,
            'showSchoolOverview' => $showSchoolOverview,
            'myAttendance' => $myAttendance,
            'todayDate' => $todayStr,
            'todayHoliday' => $todayHoliday,
        ]);
    }
}
