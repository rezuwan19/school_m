<?php

namespace App\Services\Attendance;

use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\AttendanceShift;
use App\Models\Enrollment;
use App\Models\Section;
use App\Models\Setting;
use App\Models\Teacher;
use App\Models\TeacherLeave;
use App\Models\User;
use App\Support\SchoolTime;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * O(1) batched attendance report DTO builder for A4 Landscape Print Views
 * and pure-PHP AttendanceReportPdf downloads across 4 periods:
 * daily, weekly (Sat-Fri), monthly (01-31), and yearly (Jan-Dec).
 */
class AttendanceReportBuilder
{
    public function __construct(
        private readonly HolidayCalendar $calendar
    ) {}

    /**
     * Validate request query parameters and build the normalized report DTO.
     *
     * @return array<string, mixed>
     */
    public function buildFromRequest(Request $r): array
    {
        $u = $r->user();
        abort_unless($u && $u->can('attendance.print'), 403, 'You do not have permission to print attendance PDFs.');

        $v = $r->validate([
            'type' => ['required', 'in:teacher,student'],
            'period' => ['required', 'in:daily,weekly,monthly,yearly'],
            'date' => ['nullable', 'date'],
            'week_start' => ['nullable', 'date'],
            'month' => ['nullable', 'regex:/^\d{4}-\d{2}$/'],
            'year' => ['nullable', 'integer', 'min:2000', 'max:2100'],
            'show_times' => ['nullable', 'boolean'],
            'month_layout' => ['nullable', 'in:full,split'],
            'section_id' => ['nullable', 'integer'],
            'teacher_uid' => ['nullable', 'string', 'max:40'],
            'auto_print' => ['nullable', 'boolean'],
            'download' => ['nullable', 'boolean'],
        ]);

        $tz = SchoolTime::timezone();
        $now = Carbon::now($tz);
        $todayStr = $now->toDateString();

        $type = (string) $v['type'];
        $period = (string) $v['period'];
        $date = ! empty($v['date']) ? Carbon::parse($v['date'], $tz)->toDateString() : $todayStr;

        if (! empty($v['week_start'])) {
            $weekStart = Carbon::parse($v['week_start'], $tz)->startOfWeek(Carbon::SATURDAY)->toDateString();
        } elseif (! empty($v['date'])) {
            $weekStart = Carbon::parse($v['date'], $tz)->startOfWeek(Carbon::SATURDAY)->toDateString();
        } else {
            $weekStart = $now->copy()->startOfWeek(Carbon::SATURDAY)->toDateString();
        }

        $month = ! empty($v['month']) ? (string) $v['month'] : $now->format('Y-m');
        $academicYear = AcademicYear::current();
        $yearNum = ! empty($v['year'])
            ? (int) $v['year']
            : (int) ($academicYear?->starts_on?->year ?: $now->year);

        $showTimes = $r->boolean('show_times', true);
        $monthLayout = (string) ($v['month_layout'] ?? 'full');
        $sectionId = ! empty($v['section_id']) ? (int) $v['section_id'] : null;
        $teacherUid = trim((string) ($v['teacher_uid'] ?? ''));
        $autoPrint = $r->boolean('auto_print', false);

        $school = [
            'name' => (string) Setting::get('school.name', 'School Management System'),
            'address' => trim((string) Setting::get('school.address', '')) ?: null,
            'phone' => trim((string) Setting::get('school.phone', '')) ?: null,
        ];

        $params = [
            'type' => $type,
            'period' => $period,
            'date' => $date,
            'week_start' => $weekStart,
            'month' => $month,
            'year' => $yearNum,
            'show_times' => $showTimes,
            'month_layout' => $monthLayout,
            'section_id' => $sectionId,
            'teacher_uid' => $teacherUid !== '' ? $teacherUid : null,
            'auto_print' => $autoPrint,
        ];

        $rosters = $type === 'teacher'
            ? $this->loadTeacherRoster($u, $teacherUid)
            : $this->loadStudentRoster($academicYear, $sectionId);

        return match ($period) {
            'daily' => $this->buildDaily($u, $type, $date, $todayStr, $school, $params, $rosters),
            'weekly' => $this->buildMatrix($u, $type, 'weekly', $weekStart, Carbon::parse($weekStart, $tz)->addDays(6)->toDateString(), $todayStr, $school, $params, $rosters),
            'monthly' => $this->buildMonthly($u, $type, $month, $todayStr, $school, $params, $rosters),
            'yearly' => $this->buildYearly($u, $type, $yearNum, $todayStr, $school, $params, $rosters, $academicYear),
        };
    }

    /**
     * Load active attendance-tracked teachers enforcing Headmaster privacy (! $canSeeHead).
     *
     * @return array{scope_label: string, single_teacher: ?Teacher, groups: list<array{heading: string, section: ?Section, people: Collection}>}
     */
    private function loadTeacherRoster(User $u, string $teacherUid): array
    {
        $canSeeHead = $u->hasAnyRole(['super_admin', 'principal']);
        $singleTeacher = null;

        if ($teacherUid !== '') {
            $singleTeacher = Teacher::with(['user.roles', 'attendanceShift'])
                ->where('uid', $teacherUid)
                ->firstOrFail();

            if (! $canSeeHead && $singleTeacher->user?->hasRole('head_teacher')) {
                abort(403, 'You cannot print the Headmaster attendance sheet.');
            }
            if ($singleTeacher->isAttendanceExempt()) {
                abort(404, 'Attendance tracking is exempt for this user.');
            }

            $teachers = collect([$singleTeacher]);
            $scopeLabel = ($singleTeacher->user->name ?? $singleTeacher->uid) . ' (' . $singleTeacher->uid . ')';
        } else {
            $teachers = Teacher::attendanceTracked()
                ->with(['user.roles', 'attendanceShift'])
                ->where('status', 'active')
                ->when(! $canSeeHead, fn ($q) => $q->whereDoesntHave('user.roles', fn ($rq) => $rq->where('name', 'head_teacher')))
                ->orderBy('employee_no')
                ->get();
            $scopeLabel = 'All Teachers & Staff';
        }

        return [
            'scope_label' => $scopeLabel,
            'single_teacher' => $singleTeacher,
            'groups' => [[
                'heading' => $singleTeacher
                    ? (($singleTeacher->user->name ?? $singleTeacher->uid) . ' (' . $singleTeacher->uid . ') — ' . ($singleTeacher->designation ?: 'Teacher'))
                    : 'Teacher & Staff Attendance Register',
                'section' => null,
                'people' => $teachers,
            ]],
        ];
    }

    /**
     * Load active students batched across all requested sections in O(1) queries.
     *
     * @return array{scope_label: string, single_teacher: null, groups: list<array{heading: string, section: ?Section, people: Collection}>}
     */
    private function loadStudentRoster(?AcademicYear $year, ?int $sectionId): array
    {
        $sections = Section::with('schoolClass')
            ->when($sectionId !== null, fn ($q) => $q->whereKey($sectionId))
            ->get()
            ->sortBy(fn ($s) => [$s->schoolClass->numeric_level, $s->name])
            ->values();

        $scopeLabel = ($sectionId !== null && $sections->isNotEmpty())
            ? $sections->first()->label()
            : 'All Classes & Sections';

        if (! $year || $sections->isEmpty()) {
            return [
                'scope_label' => $scopeLabel,
                'single_teacher' => null,
                'groups' => [[
                    'heading' => $scopeLabel,
                    'section' => $sections->first(),
                    'people' => collect(),
                ]],
            ];
        }

        $enrollmentsBySection = Enrollment::with('student')
            ->where('academic_year_id', $year->id)
            ->whereIn('section_id', $sections->pluck('id'))
            ->whereHas('student', fn ($q) => $q->where('status', 'active'))
            ->orderBy('section_id')
            ->orderBy('roll_no')
            ->get()
            ->groupBy('section_id');

        $groups = [];
        foreach ($sections as $sec) {
            $secEnrollments = $enrollmentsBySection->get($sec->id, collect());
            if ($secEnrollments->isEmpty() && $sectionId === null) {
                continue;
            }
            $groups[] = [
                'heading' => $sec->label(),
                'section' => $sec,
                'people' => $secEnrollments,
            ];
        }

        if ($groups === []) {
            $groups[] = [
                'heading' => $scopeLabel,
                'section' => $sections->first(),
                'people' => collect(),
            ];
        }

        return [
            'scope_label' => $scopeLabel,
            'single_teacher' => null,
            'groups' => $groups,
        ];
    }

    /**
     * Build DAILY A4 Landscape report DTO.
     *
     * @param  array<string, mixed>  $school
     * @param  array<string, mixed>  $params
     * @param  array<string, mixed>  $rosters
     * @return array<string, mixed>
     */
    private function buildDaily(
        User $u,
        string $type,
        string $date,
        string $todayStr,
        array $school,
        array $params,
        array $rosters
    ): array {
        $calMap = $this->calendar->forRange($date, $date);
        $dayInfo = $calMap[$date];

        $personIds = $this->collectPersonIds($type, $rosters['groups']);

        $recsByPerson = $personIds === []
            ? collect()
            : Attendance::query()
                ->where('person_type', $type)
                ->whereDate('attendance_date', $date)
                ->whereIn('person_id', $personIds)
                ->get()
                ->keyBy('person_id');

        $leavesByTeacher = ($type === 'teacher' && $personIds !== [])
            ? TeacherLeave::query()
                ->whereIn('teacher_id', $personIds)
                ->whereDate('leave_date', $date)
                ->get()
                ->keyBy('teacher_id')
            : collect();

        $shiftContext = $this->loadShiftDefaults();

        $totPeople = 0;
        $totP = 0;
        $totL = 0;
        $totA = 0;
        $totLV = 0;
        $totINC = 0;
        $totH = 0;

        $outGroups = [];
        foreach ($rosters['groups'] as $g) {
            $rows = [];
            $gP = 0;
            $gL = 0;
            $gA = 0;
            $gLV = 0;
            $gINC = 0;
            $gH = 0;
            $sl = 1;

            foreach ($g['people'] as $item) {
                [$personId, $uid, $name, $meta, $shiftLabel, $joinedStr] = $this->describePerson($type, $item, $g['section'], $dayInfo, $shiftContext);
                $rec = $recsByPerson->get($personId);
                $lv = $type === 'teacher' ? $leavesByTeacher->get($personId) : null;

                [$status, $code] = $this->resolveDayStatus($rec, $lv, $dayInfo, false);

                if ($code === 'P') {
                    $gP++;
                } elseif ($code === 'L') {
                    $gL++;
                } elseif ($code === 'INC') {
                    $gINC++;
                } elseif ($code === 'LV') {
                    $gLV++;
                } elseif ($code === 'H') {
                    $gH++;
                } else {
                    $gA++;
                }

                $checkIn = $rec?->check_in_at ? SchoolTime::fmt12($rec->check_in_at) : '-';
                $checkOut = $rec?->check_out_at ? SchoolTime::fmt12($rec->check_out_at) : '-';

                $workHours = '-';
                if ($rec && (int) $rec->worked_minutes > 0) {
                    $wm = (int) $rec->worked_minutes;
                    $workHours = intdiv($wm, 60) . 'h ' . sprintf('%02dm', $wm % 60);
                } elseif ($rec?->check_in_at && $rec?->check_out_at && $rec->check_out_at->gt($rec->check_in_at)) {
                    $wm = (int) $rec->check_in_at->diffInMinutes($rec->check_out_at);
                    $workHours = intdiv($wm, 60) . 'h ' . sprintf('%02dm', $wm % 60);
                }

                $deltas = [];
                if ($rec && (int) $rec->late_minutes > 0) {
                    $deltas[] = 'Late +' . (int) $rec->late_minutes . 'm';
                } elseif ($code === 'L') {
                    $deltas[] = 'Late';
                }
                if ($rec && (int) $rec->early_leave_minutes > 0) {
                    $deltas[] = 'Early -' . (int) $rec->early_leave_minutes . 'm';
                }
                if ($deltas === []) {
                    $lateEarly = match ($code) {
                        'P' => 'On Time',
                        'INC' => 'No Out',
                        'A' => 'Absent',
                        default => '-',
                    };
                } else {
                    $lateEarly = implode(', ', $deltas);
                }

                $remarks = [];
                if ($dayInfo['is_half_day']) {
                    $remarks[] = 'Half-Day (' . SchoolTime::fmt12($dayInfo['half_day_end']) . ')';
                }
                if ($lv) {
                    $remarks[] = 'Leave: ' . ($lv->reason ?: ucfirst((string) ($lv->leave_type ?: 'Approved')));
                } elseif ($dayInfo['is_holiday'] && $dayInfo['title']) {
                    $remarks[] = (string) $dayInfo['title'];
                }
                if ($rec && $rec->is_manual_override) {
                    $remarks[] = 'Manual';
                } elseif ($rec && $rec->source && $remarks === []) {
                    $remarks[] = ucfirst((string) $rec->source);
                }

                $rows[] = [
                    'sl' => $sl++,
                    'uid' => $uid,
                    'name' => $name,
                    'meta' => $meta,
                    'shift' => $shiftLabel,
                    'status' => $this->statusLabel($code),
                    'code' => $code,
                    'check_in' => $checkIn,
                    'check_out' => $checkOut,
                    'work_hours' => $workHours,
                    'late_early' => $lateEarly,
                    'remarks' => $remarks !== [] ? implode(' · ', $remarks) : '-',
                ];
            }

            $gTotal = count($rows);
            $gAtt = $gP + $gL + $gINC;
            $gDenom = $dayInfo['is_holiday'] ? 0 : $gTotal;
            $gRate = $gDenom > 0 ? round(($gAtt / $gDenom) * 100, 1) : 0.0;

            $totPeople += $gTotal;
            $totP += $gP;
            $totL += $gL;
            $totA += $gA;
            $totLV += $gLV;
            $totINC += $gINC;
            $totH += $gH;

            $outGroups[] = [
                'heading' => $g['heading'],
                'subheading' => "Total: {$gTotal} | Present: {$gP} | Late: {$gL} | Absent: {$gA}" . ($type === 'teacher' ? " | Leave: {$gLV}" : ''),
                'rows' => $rows,
                'totals' => [
                    'total' => $gTotal,
                    'attended' => $gAtt,
                    'present' => $gP,
                    'late' => $gL,
                    'absent' => $gA,
                    'leave' => $gLV,
                    'incomplete' => $gINC,
                    'holiday' => $gH,
                    'rate' => $gRate,
                ],
            ];
        }

        $totAtt = $totP + $totL + $totINC;
        $denom = $dayInfo['is_holiday'] ? 0 : $totPeople;
        $overallRate = $denom > 0 ? round(($totAtt / $denom) * 100, 1) : 0.0;

        $dateLabel = Carbon::parse($date, SchoolTime::timezone())->format('d M Y (l)');
        $dayBadge = $dayInfo['is_holiday']
            ? 'Holiday: ' . $dayInfo['title']
            : ($dayInfo['is_half_day'] ? 'Half-Day Closing: ' . SchoolTime::fmt12($dayInfo['half_day_end']) : 'Full Working Day');

        return [
            'type' => $type,
            'period' => 'daily',
            'school' => $school,
            'title' => $type === 'teacher'
                ? 'DAILY TEACHER & STAFF ATTENDANCE REPORT'
                : 'DAILY STUDENT ATTENDANCE REPORT',
            'subtitle' => "Date: {$dateLabel}  ·  Scope: {$rosters['scope_label']}  ·  {$dayBadge}",
            'generated_at' => Carbon::now(SchoolTime::timezone())->format('d M Y, h:i A'),
            'generated_by' => (string) ($u->name ?? 'Staff'),
            'params' => $params,
            'kpis' => [
                ['label' => $type === 'teacher' ? 'Total Staff' : 'Total Students', 'value' => (string) $totPeople, 'tone' => 'neutral'],
                ['label' => 'Present', 'value' => (string) $totP, 'tone' => 'present'],
                ['label' => 'Late', 'value' => (string) $totL, 'tone' => 'late'],
                ['label' => 'Absent', 'value' => (string) $totA, 'tone' => 'absent'],
                ['label' => 'Leave / Inc', 'value' => "{$totLV} / {$totINC}", 'tone' => 'leave'],
                ['label' => 'Daily Rate', 'value' => number_format($overallRate, 1) . '%', 'tone' => 'rate'],
            ],
            'groups' => $outGroups,
        ];
    }

    /**
     * Build MONTHLY (01..28/30/31) A4 Landscape matrix DTO.
     *
     * @param  array<string, mixed>  $school
     * @param  array<string, mixed>  $params
     * @param  array<string, mixed>  $rosters
     * @return array<string, mixed>
     */
    private function buildMonthly(
        User $u,
        string $type,
        string $month,
        string $todayStr,
        array $school,
        array $params,
        array $rosters
    ): array {
        $tz = SchoolTime::timezone();
        $mStart = Carbon::createFromFormat('Y-m-d', $month . '-01', $tz)->startOfMonth();
        $mEnd = $mStart->copy()->endOfMonth();

        return $this->buildMatrix(
            $u,
            $type,
            'monthly',
            $mStart->toDateString(),
            $mEnd->toDateString(),
            $todayStr,
            $school,
            $params,
            $rosters
        );
    }

    /**
     * Shared O(1) matrix builder for WEEKLY (7 days Sat-Fri) and MONTHLY (28-31 days).
     *
     * @param  array<string, mixed>  $school
     * @param  array<string, mixed>  $params
     * @param  array<string, mixed>  $rosters
     * @return array<string, mixed>
     */
    private function buildMatrix(
        User $u,
        string $type,
        string $period,
        string $startDate,
        string $endDate,
        string $todayStr,
        array $school,
        array $params,
        array $rosters
    ): array {
        $tz = SchoolTime::timezone();
        $calMap = $this->calendar->forRange($startDate, $endDate);
        $personIds = $this->collectPersonIds($type, $rosters['groups']);

        $recsByPerson = $personIds === []
            ? collect()
            : Attendance::query()
                ->select(['id', 'person_id', 'attendance_date', 'status', 'check_in_at', 'check_out_at'])
                ->where('person_type', $type)
                ->whereIn('person_id', $personIds)
                ->whereBetween('attendance_date', [$startDate, $endDate])
                ->get()
                ->groupBy('person_id');

        $leavesByTeacher = ($type === 'teacher' && $personIds !== [])
            ? TeacherLeave::query()
                ->select(['id', 'teacher_id', 'leave_date', 'leave_type', 'reason'])
                ->whereIn('teacher_id', $personIds)
                ->whereBetween('leave_date', [$startDate, $endDate])
                ->get()
                ->groupBy('teacher_id')
            : collect();

        $days = [];
        $workingDaysElapsed = 0;
        $holidayCount = 0;
        $halfDayCount = 0;

        foreach ($calMap as $dStr => $info) {
            $dt = Carbon::parse($dStr, $tz);
            $isFuture = $dStr > $todayStr;
            if ($info['is_holiday']) {
                $holidayCount++;
            } elseif (! $isFuture) {
                $workingDaysElapsed++;
            }
            if ($info['is_half_day']) {
                $halfDayCount++;
            }

            $days[] = [
                'date' => $dStr,
                'dow' => $dt->format('D'),
                'dow_short' => substr($dt->format('D'), 0, 2),
                'day_num' => $dt->format('d'),
                'label' => $dt->format('D d M'),
                'is_holiday' => $info['is_holiday'],
                'is_half_day' => $info['is_half_day'],
                'half_day_end' => $info['half_day_end'] ? SchoolTime::fmt12($info['half_day_end']) : null,
                'holiday_title' => $info['title'],
                'is_future' => $isFuture,
            ];
        }

        $shiftContext = $this->loadShiftDefaults();

        $totPeople = 0;
        $totP = 0;
        $totL = 0;
        $totA = 0;
        $totLV = 0;
        $totINC = 0;
        $totWorkSlots = 0;

        $outGroups = [];
        foreach ($rosters['groups'] as $g) {
            $rows = [];
            $gP = 0;
            $gL = 0;
            $gA = 0;
            $gLV = 0;
            $gINC = 0;
            $gWorkSlots = 0;
            $sl = 1;

            foreach ($g['people'] as $item) {
                [$personId, $uid, $name, $meta, , $joinedStr] = $this->describePerson($type, $item, $g['section'], null, $shiftContext);

                $pRecs = ($recsByPerson->get($personId) ?? collect())
                    ->keyBy(fn ($a) => $a->attendance_date instanceof \DateTimeInterface
                        ? $a->attendance_date->format('Y-m-d')
                        : substr((string) $a->attendance_date, 0, 10));

                $pLeaves = $type === 'teacher'
                    ? ($leavesByTeacher->get($personId) ?? collect())
                        ->keyBy(fn ($l) => $l->leave_date instanceof \DateTimeInterface
                            ? $l->leave_date->format('Y-m-d')
                            : substr((string) $l->leave_date, 0, 10))
                    : collect();

                $cells = [];
                $p = 0;
                $l = 0;
                $a = 0;
                $lvCnt = 0;
                $inc = 0;
                $work = 0;

                foreach ($days as $dayMeta) {
                    $dStr = $dayMeta['date'];
                    $info = $calMap[$dStr];
                    $rec = $pRecs->get($dStr);
                    $lv = $pLeaves->get($dStr);
                    $isPreJoin = $joinedStr !== null && $dStr < $joinedStr;
                    $isInactiveSlot = ($dayMeta['is_future'] || $isPreJoin) && ! $rec && ! $lv;

                    [$status, $code] = $this->resolveDayStatus($rec, $lv, $info, $isInactiveSlot);

                    if ($code !== 'H' && $code !== '-') {
                        $work++;
                        if ($code === 'P') {
                            $p++;
                        } elseif ($code === 'L') {
                            $l++;
                        } elseif ($code === 'INC') {
                            $inc++;
                        } elseif ($code === 'LV') {
                            $lvCnt++;
                        } elseif ($code === 'A') {
                            $a++;
                        }
                    }

                    $cells[] = [
                        'date' => $dStr,
                        'code' => $code,
                        'status' => $this->statusLabel($code),
                        'in' => $rec?->check_in_at ? SchoolTime::fmt12($rec->check_in_at, '') : '',
                        'out' => $rec?->check_out_at ? SchoolTime::fmt12($rec->check_out_at, '') : '',
                        'in_compact' => $rec?->check_in_at ? SchoolTime::fmt12Compact($rec->check_in_at, '') : '',
                        'out_compact' => $rec?->check_out_at ? SchoolTime::fmt12Compact($rec->check_out_at, '') : '',
                        'is_holiday' => $dayMeta['is_holiday'],
                        'is_half_day' => $dayMeta['is_half_day'],
                        'is_future' => $dayMeta['is_future'],
                    ];
                }

                $attended = $p + $l + $inc;
                $rate = $work > 0 ? round(($attended / $work) * 100, 1) : 0.0;

                $gP += $p;
                $gL += $l;
                $gA += $a;
                $gLV += $lvCnt;
                $gINC += $inc;
                $gWorkSlots += $work;

                $rows[] = [
                    'sl' => $sl++,
                    'uid' => $uid,
                    'name' => $name,
                    'meta' => $meta,
                    'cells' => $cells,
                    'summary' => [
                        'attended' => $attended,
                        'working' => $work,
                        'present' => $p,
                        'late' => $l,
                        'absent' => $a,
                        'leave' => $lvCnt,
                        'incomplete' => $inc,
                        'rate' => $rate,
                    ],
                ];
            }

            $gCount = count($rows);
            $gAtt = $gP + $gL + $gINC;
            $gRate = $gWorkSlots > 0 ? round(($gAtt / $gWorkSlots) * 100, 1) : 0.0;

            $totPeople += $gCount;
            $totP += $gP;
            $totL += $gL;
            $totA += $gA;
            $totLV += $gLV;
            $totINC += $gINC;
            $totWorkSlots += $gWorkSlots;

            $periodTag = $period === 'weekly'
                ? Carbon::parse($startDate, $tz)->format('d M') . ' – ' . Carbon::parse($endDate, $tz)->format('d M Y')
                : Carbon::parse($startDate, $tz)->format('F Y');

            $outGroups[] = [
                'heading' => $g['heading'] . ' — ' . $periodTag,
                'subheading' => ($type === 'teacher' ? 'Staff: ' : 'Students: ') . $gCount . ' | Working Days Elapsed: ' . $workingDaysElapsed . ' | Holidays: ' . $holidayCount,
                'days' => $days,
                'rows' => $rows,
                'totals' => [
                    'total' => $gCount,
                    'working_days' => $workingDaysElapsed,
                    'working_slots' => $gWorkSlots,
                    'attended' => $gAtt,
                    'present' => $gP,
                    'late' => $gL,
                    'absent' => $gA,
                    'leave' => $gLV,
                    'incomplete' => $gINC,
                    'rate' => $gRate,
                ],
            ];
        }

        $totAtt = $totP + $totL + $totINC;
        $overallRate = $totWorkSlots > 0 ? round(($totAtt / $totWorkSlots) * 100, 1) : 0.0;

        if ($period === 'weekly') {
            $sFmt = Carbon::parse($startDate, $tz)->format('D, d M Y');
            $eFmt = Carbon::parse($endDate, $tz)->format('D, d M Y');
            $title = $type === 'teacher'
                ? 'WEEKLY TEACHER & STAFF ATTENDANCE MATRIX'
                : 'WEEKLY STUDENT ATTENDANCE MATRIX';
            $subtitle = "Week: {$sFmt} – {$eFmt}  ·  Scope: {$rosters['scope_label']}  ·  Working Days Elapsed: {$workingDaysElapsed}";
            $rateLabel = 'Weekly Rate';
        } else {
            $mLabel = Carbon::parse($startDate, $tz)->format('F Y');
            if ($type === 'teacher' && $rosters['single_teacher'] !== null) {
                $title = 'INDIVIDUAL TEACHER MONTHLY ATTENDANCE SHEET';
            } elseif ($type === 'teacher') {
                $title = 'MONTHLY TEACHER & STAFF ATTENDANCE MATRIX';
            } else {
                $title = 'MONTHLY STUDENT ATTENDANCE SUMMARY & MATRIX';
            }
            $subtitle = "Month: {$mLabel}  ·  Scope: {$rosters['scope_label']}  ·  Working Days Elapsed: {$workingDaysElapsed}  ·  Holidays: {$holidayCount}";
            $rateLabel = 'Monthly Rate';
        }

        return [
            'type' => $type,
            'period' => $period,
            'school' => $school,
            'title' => $title,
            'subtitle' => $subtitle,
            'generated_at' => Carbon::now($tz)->format('d M Y, h:i A'),
            'generated_by' => (string) ($u->name ?? 'Staff'),
            'params' => $params,
            'kpis' => [
                ['label' => $type === 'teacher' ? 'Total Staff' : 'Total Students', 'value' => (string) $totPeople, 'tone' => 'neutral'],
                ['label' => 'Present Days', 'value' => (string) $totP, 'tone' => 'present'],
                ['label' => 'Late Days', 'value' => (string) $totL, 'tone' => 'late'],
                ['label' => 'Absent Days', 'value' => (string) $totA, 'tone' => 'absent'],
                ['label' => 'Leave / Inc', 'value' => "{$totLV} / {$totINC}", 'tone' => 'leave'],
                ['label' => $rateLabel, 'value' => number_format($overallRate, 1) . '%', 'tone' => 'rate'],
            ],
            'groups' => $outGroups,
        ];
    }

    /**
     * Build YEARLY (Jan-Dec) A4 Landscape matrix DTO using lightweight stdClass queries (zero Eloquent hydration across 365 days).
     *
     * @param  array<string, mixed>  $school
     * @param  array<string, mixed>  $params
     * @param  array<string, mixed>  $rosters
     * @return array<string, mixed>
     */
    private function buildYearly(
        User $u,
        string $type,
        int $yearNum,
        string $todayStr,
        array $school,
        array $params,
        array $rosters,
        ?AcademicYear $academicYear
    ): array {
        $tz = SchoolTime::timezone();
        $startDate = sprintf('%04d-01-01', $yearNum);
        $endDate = sprintf('%04d-12-31', $yearNum);

        $calMap = $this->calendar->forRange($startDate, $endDate);
        $personIds = $this->collectPersonIds($type, $rosters['groups']);

        $attMap = [];
        if ($personIds !== []) {
            $rawAtt = DB::table('attendances')
                ->select(['person_id', 'attendance_date', 'status'])
                ->where('person_type', $type)
                ->whereIn('person_id', $personIds)
                ->whereBetween('attendance_date', [$startDate, $endDate])
                ->get();

            foreach ($rawAtt as $r) {
                $dKey = substr((string) $r->attendance_date, 0, 10);
                $attMap[(int) $r->person_id][$dKey] = (string) $r->status;
            }
        }

        $leaveMap = [];
        if ($type === 'teacher' && $personIds !== []) {
            $rawLeaves = DB::table('teacher_leaves')
                ->select(['teacher_id', 'leave_date'])
                ->whereIn('teacher_id', $personIds)
                ->whereBetween('leave_date', [$startDate, $endDate])
                ->get();

            foreach ($rawLeaves as $lv) {
                $dKey = substr((string) $lv->leave_date, 0, 10);
                $leaveMap[(int) $lv->teacher_id][$dKey] = true;
            }
        }

        $daysByMonth = array_fill(1, 12, []);
        $monthWorkingDays = array_fill(1, 12, 0);
        foreach ($calMap as $dStr => $info) {
            $mIdx = (int) substr($dStr, 5, 2);
            $isFuture = $dStr > $todayStr;
            if (! $info['is_holiday'] && ! $isFuture) {
                $monthWorkingDays[$mIdx]++;
            }
            $daysByMonth[$mIdx][] = [
                'date' => $dStr,
                'is_holiday' => $info['is_holiday'],
                'is_future' => $isFuture,
            ];
        }

        $shortNames = [1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'May', 6 => 'Jun', 7 => 'Jul', 8 => 'Aug', 9 => 'Sep', 10 => 'Oct', 11 => 'Nov', 12 => 'Dec'];
        $monthsMeta = [];
        $annualWorkingDays = 0;
        for ($m = 1; $m <= 12; $m++) {
            $annualWorkingDays += $monthWorkingDays[$m];
            $monthsMeta[] = [
                'ym' => sprintf('%04d-%02d', $yearNum, $m),
                'short' => $shortNames[$m],
                'working_days' => $monthWorkingDays[$m],
            ];
        }

        $shiftContext = $this->loadShiftDefaults();

        $totPeople = 0;
        $totP = 0;
        $totL = 0;
        $totA = 0;
        $totLV = 0;
        $totINC = 0;
        $totWorkSlots = 0;

        $outGroups = [];
        foreach ($rosters['groups'] as $g) {
            $rows = [];
            $gP = 0;
            $gL = 0;
            $gA = 0;
            $gLV = 0;
            $gINC = 0;
            $gWorkSlots = 0;
            $sl = 1;

            foreach ($g['people'] as $item) {
                [$personId, $uid, $name, $meta, , $joinedStr] = $this->describePerson($type, $item, $g['section'], null, $shiftContext);
                $pAtt = $attMap[$personId] ?? [];
                $pLv = $leaveMap[$personId] ?? [];

                $cells = [];
                $yrP = 0;
                $yrL = 0;
                $yrA = 0;
                $yrLV = 0;
                $yrINC = 0;
                $yrWork = 0;

                for ($m = 1; $m <= 12; $m++) {
                    $mP = 0;
                    $mL = 0;
                    $mA = 0;
                    $mLV = 0;
                    $mINC = 0;
                    $mWork = 0;

                    foreach ($daysByMonth[$m] as $dm) {
                        $dStr = $dm['date'];
                        $rawSt = $pAtt[$dStr] ?? null;
                        $hasLv = isset($pLv[$dStr]);

                        if ($rawSt !== null) {
                            if ($rawSt === 'holiday') {
                                continue;
                            }
                            $mWork++;
                            if ($rawSt === 'late') {
                                $mL++;
                            } elseif ($rawSt === 'incomplete_punch') {
                                $mINC++;
                            } elseif ($rawSt === 'leave') {
                                $mLV++;
                            } elseif ($rawSt === 'absent') {
                                $mA++;
                            } else {
                                $mP++;
                            }
                        } elseif ($hasLv) {
                            $mWork++;
                            $mLV++;
                        } elseif ($dm['is_holiday']) {
                            continue;
                        } elseif ($dm['is_future'] || ($joinedStr !== null && $dStr < $joinedStr)) {
                            continue;
                        } else {
                            $mWork++;
                            $mA++;
                        }
                    }

                    $mAtt = $mP + $mL + $mINC;
                    $mRate = $mWork > 0 ? round(($mAtt / $mWork) * 100, 1) : 0.0;

                    $yrP += $mP;
                    $yrL += $mL;
                    $yrA += $mA;
                    $yrLV += $mLV;
                    $yrINC += $mINC;
                    $yrWork += $mWork;

                    $cells[] = [
                        'attended' => $mAtt,
                        'working' => $mWork,
                        'present' => $mP,
                        'late' => $mL,
                        'absent' => $mA,
                        'leave' => $mLV,
                        'incomplete' => $mINC,
                        'rate' => $mRate,
                    ];
                }

                $yrAtt = $yrP + $yrL + $yrINC;
                $yrRate = $yrWork > 0 ? round(($yrAtt / $yrWork) * 100, 1) : 0.0;

                $gP += $yrP;
                $gL += $yrL;
                $gA += $yrA;
                $gLV += $yrLV;
                $gINC += $yrINC;
                $gWorkSlots += $yrWork;

                $rows[] = [
                    'sl' => $sl++,
                    'uid' => $uid,
                    'name' => $name,
                    'meta' => $meta,
                    'cells' => $cells,
                    'summary' => [
                        'attended' => $yrAtt,
                        'working' => $yrWork,
                        'present' => $yrP,
                        'late' => $yrL,
                        'absent' => $yrA,
                        'leave' => $yrLV,
                        'incomplete' => $yrINC,
                        'rate' => $yrRate,
                    ],
                ];
            }

            $gCount = count($rows);
            $gAtt = $gP + $gL + $gINC;
            $gRate = $gWorkSlots > 0 ? round(($gAtt / $gWorkSlots) * 100, 1) : 0.0;

            $totPeople += $gCount;
            $totP += $gP;
            $totL += $gL;
            $totA += $gA;
            $totLV += $gLV;
            $totINC += $gINC;
            $totWorkSlots += $gWorkSlots;

            $outGroups[] = [
                'heading' => $g['heading'] . " — Annual Matrix ({$yearNum})",
                'subheading' => ($type === 'teacher' ? 'Staff: ' : 'Students: ') . $gCount . ' | Annual Working Days Elapsed: ' . $annualWorkingDays,
                'months' => $monthsMeta,
                'rows' => $rows,
                'totals' => [
                    'total' => $gCount,
                    'working_days' => $annualWorkingDays,
                    'working_slots' => $gWorkSlots,
                    'attended' => $gAtt,
                    'present' => $gP,
                    'late' => $gL,
                    'absent' => $gA,
                    'leave' => $gLV,
                    'incomplete' => $gINC,
                    'rate' => $gRate,
                ],
            ];
        }

        $totAtt = $totP + $totL + $totINC;
        $overallRate = $totWorkSlots > 0 ? round(($totAtt / $totWorkSlots) * 100, 1) : 0.0;

        return [
            'type' => $type,
            'period' => 'yearly',
            'school' => $school,
            'title' => $type === 'teacher'
                ? "YEARLY TEACHER & STAFF ATTENDANCE MATRIX ({$yearNum})"
                : "YEARLY STUDENT ATTENDANCE MATRIX ({$yearNum})",
            'subtitle' => "Year: Jan – Dec {$yearNum}  ·  Scope: {$rosters['scope_label']}  ·  Working Days Elapsed: {$annualWorkingDays}",
            'generated_at' => Carbon::now($tz)->format('d M Y, h:i A'),
            'generated_by' => (string) ($u->name ?? 'Staff'),
            'params' => $params,
            'kpis' => [
                ['label' => $type === 'teacher' ? 'Total Staff' : 'Total Students', 'value' => (string) $totPeople, 'tone' => 'neutral'],
                ['label' => 'Present Days', 'value' => (string) $totP, 'tone' => 'present'],
                ['label' => 'Late Days', 'value' => (string) $totL, 'tone' => 'late'],
                ['label' => 'Absent Days', 'value' => (string) $totA, 'tone' => 'absent'],
                ['label' => 'Leave / Inc', 'value' => "{$totLV} / {$totINC}", 'tone' => 'leave'],
                ['label' => 'Annual Rate', 'value' => number_format($overallRate, 1) . '%', 'tone' => 'rate'],
            ],
            'groups' => $outGroups,
        ];
    }

    /**
     * @param  list<array{heading: string, section: ?Section, people: Collection}>  $groups
     * @return list<int>
     */
    private function collectPersonIds(string $type, array $groups): array
    {
        $ids = [];
        foreach ($groups as $g) {
            foreach ($g['people'] as $item) {
                $ids[] = $type === 'teacher' ? (int) $item->id : (int) $item->student_id;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * @return array{default_shift: ?AttendanceShift, teacher_start: string, student_start: string, end_time: string}
     */
    private function loadShiftDefaults(): array
    {
        $defaultShift = AttendanceShift::query()
            ->where('is_default', true)
            ->where('is_active', true)
            ->orderBy('id')
            ->first();

        $studentStart = trim((string) Setting::get('attendance.start_time', '09:00')) ?: '09:00';
        $teacherStart = trim((string) Setting::get('attendance.teacher_start_time', '')) ?: $studentStart;
        $endTime = trim((string) Setting::get('attendance.end_time', '16:00')) ?: '16:00';

        return [
            'default_shift' => $defaultShift,
            'teacher_start' => $teacherStart,
            'student_start' => $studentStart,
            'end_time' => $endTime,
        ];
    }

    /**
     * @param  ?array<string, mixed>  $dayInfo
     * @param  array{default_shift: ?AttendanceShift, teacher_start: string, student_start: string, end_time: string}  $shiftCtx
     * @return array{0: int, 1: string, 2: string, 3: string, 4: string, 5: ?string}
     */
    private function describePerson(
        string $type,
        mixed $item,
        ?Section $section,
        ?array $dayInfo,
        array $shiftCtx
    ): array {
        if ($type === 'teacher') {
            /** @var Teacher $t */
            $t = $item;
            $shift = ($t->relationLoaded('attendanceShift') && $t->attendanceShift && $t->attendanceShift->is_active)
                ? $t->attendanceShift
                : $shiftCtx['default_shift'];

            $start = trim((string) ($shift?->start_time ?: $shiftCtx['teacher_start']));
            $end = trim((string) ($shift?->end_time ?: $shiftCtx['end_time']));
            if ($dayInfo && $dayInfo['is_half_day'] && $dayInfo['half_day_end']) {
                $end = (string) $dayInfo['half_day_end'];
            }

            $shiftLabel = ($dayInfo && $dayInfo['is_holiday'])
                ? 'Holiday'
                : (SchoolTime::fmt12($start) . ' – ' . SchoolTime::fmt12($end));

            return [
                (int) $t->id,
                (string) $t->uid,
                (string) ($t->user->name ?? $t->employee_no ?? '-'),
                (string) ($t->designation ?: 'Teacher'),
                $shiftLabel,
                $t->joined_on?->format('Y-m-d'),
            ];
        }

        /** @var Enrollment $enr */
        $enr = $item;
        $student = $enr->student;
        $roll = $enr->roll_no !== null ? 'Roll ' . $enr->roll_no : 'Roll -';
        $meta = $section ? ($roll . ' · ' . $section->label()) : $roll;

        $start = $shiftCtx['student_start'];
        $end = ($dayInfo && $dayInfo['is_half_day'] && $dayInfo['half_day_end'])
            ? (string) $dayInfo['half_day_end']
            : $shiftCtx['end_time'];

        $shiftLabel = ($dayInfo && $dayInfo['is_holiday'])
            ? 'Holiday'
            : (SchoolTime::fmt12($start) . ' – ' . SchoolTime::fmt12($end));

        return [
            (int) $enr->student_id,
            (string) ($student->uid ?? '-'),
            (string) ($student->name ?? '-'),
            $meta,
            $shiftLabel,
            null,
        ];
    }

    /**
     * @param  array<string, mixed>  $dayInfo
     * @return array{0: string, 1: string}
     */
    private function resolveDayStatus(?Attendance $rec, ?TeacherLeave $lv, array $dayInfo, bool $isInactiveSlot): array
    {
        if ($rec !== null) {
            $st = (string) $rec->status;

            return match ($st) {
                'present' => ['present', 'P'],
                'late' => ['late', 'L'],
                'incomplete_punch' => ['incomplete_punch', 'INC'],
                'leave' => ['leave', 'LV'],
                'holiday' => ['holiday', 'H'],
                'absent' => ['absent', 'A'],
                default => ['present', 'P'],
            };
        }

        if ($lv !== null) {
            return ['leave', 'LV'];
        }

        if (! empty($dayInfo['is_holiday'])) {
            return ['holiday', 'H'];
        }

        if ($isInactiveSlot) {
            return ['upcoming', '-'];
        }

        return ['absent', 'A'];
    }

    private function statusLabel(string $code): string
    {
        return match ($code) {
            'P' => 'Present',
            'L' => 'Late',
            'A' => 'Absent',
            'LV' => 'Leave',
            'H' => 'Holiday',
            'INC' => 'Incomplete',
            '-' => 'Upcoming',
            default => $code,
        };
    }
}
