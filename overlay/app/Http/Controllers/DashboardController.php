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
        $activeTeachers = Teacher::where('status', 'active')->count();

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

        $classAttendance = collect();
        if ($user && $user->can('attendance.view')) {
            $year = AcademicYear::current();
            if ($year) {
                $sections = Section::with(['schoolClass', 'classTeacher.user'])
                    ->get()
                    ->sortBy(fn ($s) => [$s->schoolClass->numeric_level, $s->name])
                    ->values();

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
            'todayDate' => $todayStr,
            'todayHoliday' => $todayHoliday,
        ]);
    }
}
