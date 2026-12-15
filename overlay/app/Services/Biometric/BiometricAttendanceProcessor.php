<?php

namespace App\Services\Biometric;

use App\Models\Attendance;
use App\Models\BiometricRawLog;
use App\Models\BiometricUserMapping;
use App\Models\Teacher;
use App\Models\TeacherLeave;
use App\Services\Attendance\HolidayCalendar;
use App\Support\SchoolTime;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class BiometricAttendanceProcessor
{
    public function __construct(
        private readonly AttendanceRuleResolver $rules,
        private readonly HolidayCalendar $holidays,
    ) {}

    /**
     * Process all raw biometric punches for a teacher on a single date and upsert `attendances`.
     * Protects manually edited/overridden records unless `$force = true`.
     */
    public function processTeacherDate(Teacher $teacher, CarbonInterface|string $date, bool $force = false): ?Attendance
    {
        $tz = SchoolTime::timezone();
        $dateObj = $date instanceof CarbonInterface
            ? CarbonImmutable::instance($date)->setTimezone($tz)
            : CarbonImmutable::parse($date, $tz);
        $dateStr = $dateObj->format('Y-m-d');

        $existing = Attendance::query()
            ->where('person_type', 'teacher')
            ->where('person_id', $teacher->id)
            ->whereDate('attendance_date', $dateStr)
            ->first();

        if ($this->isManualProtected($existing) && ! $force) {
            return $existing;
        }

        $rawLogs = BiometricRawLog::query()
            ->where('teacher_id', $teacher->id)
            ->whereBetween('punched_at', ["{$dateStr} 00:00:00", "{$dateStr} 23:59:59"])
            ->orderBy('punched_at')
            ->orderBy('id')
            ->get();

        if ($rawLogs->isEmpty()) {
            return $existing;
        }

        $rule = $this->rules->resolve($teacher, $dateStr);
        $keptLogs = $this->filterRapidTaps($rawLogs, $rule['min_gap_seconds'], $tz);

        if ($keptLogs->isEmpty()) {
            return $existing;
        }

        $firstPunchAt = $this->punchTime($keptLogs->first(), $tz);
        $lastPunchAt = $this->punchTime($keptLogs->last(), $tz);
        $punchCount = $keptLogs->count();

        $breakMinutes = $this->calculatePairedDurationMinutes(
            $keptLogs,
            ZktecoPayloadParser::STATE_BREAK_OUT,
            ZktecoPayloadParser::STATE_BREAK_IN,
            $tz
        );
        $overtimeMinutes = $this->calculatePairedDurationMinutes(
            $keptLogs,
            ZktecoPayloadParser::STATE_OVERTIME_IN,
            ZktecoPayloadParser::STATE_OVERTIME_OUT,
            $tz
        );

        [$checkInAt, $checkOutAt, $isIncompletePunch] = $this->resolveCheckInAndOut($keptLogs, $rule, $tz);

        // Single-grace late calculation: late_cutoff = shift_start_at + late_after_minutes
        $isLate = false;
        $lateMinutes = 0;
        if ($checkInAt !== null) {
            $lateCutoff = $rule['late_cutoff_at'];
            if ($checkInAt->greaterThan($lateCutoff)) {
                $isLate = true;
                $diffSeconds = $checkInAt->getTimestamp() - $lateCutoff->getTimestamp();
                $lateMinutes = max(1, (int) floor($diffSeconds / 60));
            }
        }

        // Working duration, early leave, and half-day calculation
        $workedMinutes = 0;
        $isEarlyLeave = false;
        $earlyLeaveMinutes = 0;
        $isHalfDay = false;

        if ($checkInAt !== null && $checkOutAt !== null && $checkOutAt->greaterThan($checkInAt)) {
            $grossMinutes = (int) floor(($checkOutAt->getTimestamp() - $checkInAt->getTimestamp()) / 60);
            $workedMinutes = max(0, $grossMinutes - $breakMinutes);

            if ($checkOutAt->lessThan($rule['early_leave_cutoff_at'])) {
                $isEarlyLeave = true;
                $earlySeconds = max(0, $rule['shift_end_at']->getTimestamp() - $checkOutAt->getTimestamp());
                $earlyLeaveMinutes = max(1, (int) floor($earlySeconds / 60));
            }

            if (empty($rule['is_scheduled_half_day']) && $rule['half_day_minutes'] > 0 && $workedMinutes < $rule['half_day_minutes']) {
                $isHalfDay = true;
            }
        }

        // Resolve final attendance status
        if ($isIncompletePunch) {
            $status = 'incomplete_punch';
        } elseif ($isHalfDay) {
            $status = 'half_day';
        } elseif ($isLate) {
            $status = 'late';
        } else {
            $status = 'present';
        }

        $attributes = [
            'person_type' => 'teacher',
            'person_id' => $teacher->id,
            'attendance_date' => $dateStr,
            'check_in_at' => $checkInAt?->format('Y-m-d H:i:s'),
            'check_out_at' => $checkOutAt?->format('Y-m-d H:i:s'),
            'status' => $status,
            'source' => 'biometric',
            'shift_id' => $rule['shift_id'],
            'first_punch_at' => $firstPunchAt->format('Y-m-d H:i:s'),
            'last_punch_at' => $lastPunchAt->format('Y-m-d H:i:s'),
            'punch_count' => $punchCount,
            'break_minutes' => $breakMinutes,
            'worked_minutes' => $workedMinutes,
            'overtime_minutes' => $overtimeMinutes,
            'is_late' => $isLate,
            'late_minutes' => $lateMinutes,
            'is_early_leave' => $isEarlyLeave,
            'early_leave_minutes' => $earlyLeaveMinutes,
            'is_half_day' => $isHalfDay,
            'is_incomplete_punch' => $isIncompletePunch,
        ];

        if ($force) {
            $attributes['is_manual_override'] = false;
        }

        if ($existing) {
            $existing->update($attributes);
            $attendance = $existing->fresh();
        } else {
            $attendance = Attendance::query()->create($attributes);
        }

        // Audit linking: mark all raw logs for this teacher-date as processed & linked
        BiometricRawLog::query()
            ->whereIn('id', $rawLogs->pluck('id'))
            ->update([
                'attendance_id' => $attendance->id,
                'processing_status' => 'processed',
                'processed_at' => now(),
                'error_message' => null,
            ]);

        return $attendance;
    }

    /**
     * Retroactively recalculate attendance for a teacher over an inclusive date range.
     */
    public function recalculateForTeacherRange(
        Teacher $teacher,
        CarbonInterface|string $fromDate,
        CarbonInterface|string $toDate,
        bool $force = false
    ): int {
        $tz = SchoolTime::timezone();
        $start = $fromDate instanceof CarbonInterface
            ? CarbonImmutable::instance($fromDate)->setTimezone($tz)->startOfDay()
            : CarbonImmutable::parse($fromDate, $tz)->startOfDay();
        $end = $toDate instanceof CarbonInterface
            ? CarbonImmutable::instance($toDate)->setTimezone($tz)->startOfDay()
            : CarbonImmutable::parse($toDate, $tz)->startOfDay();

        if ($end->lessThan($start)) {
            [$start, $end] = [$end, $start];
        }

        $processedDays = 0;
        $cursor = $start;
        while ($cursor->lessThanOrEqualTo($end)) {
            $result = $this->processTeacherDate($teacher, $cursor, $force);
            if ($result !== null) {
                $processedDays++;
            }
            $cursor = $cursor->addDay();
        }

        return $processedDays;
    }

    /**
     * Link previously unmapped raw punches matching a newly created/updated mapping and recalculate affected dates.
     */
    public function linkAndRecalculateForMapping(
        BiometricUserMapping $mapping,
        ?string $fromDate = null,
        ?string $toDate = null,
        bool $force = false
    ): int {
        if (! $mapping->is_active) {
            return 0;
        }

        $teacher = $mapping->teacher ?? Teacher::query()->find($mapping->teacher_id);
        if (! $teacher) {
            return 0;
        }

        $query = BiometricRawLog::query()
            ->where('device_user_id', $mapping->device_user_id)
            ->whereNull('teacher_id');

        if ($mapping->biometric_device_id !== null) {
            $query->where('biometric_device_id', $mapping->biometric_device_id);
        }

        if ($fromDate !== null) {
            $query->where('punched_at', '>=', "{$fromDate} 00:00:00");
        }
        if ($toDate !== null) {
            $query->where('punched_at', '<=', "{$toDate} 23:59:59");
        }

        $unmappedLogs = $query->orderBy('punched_at')->get();
        if ($unmappedLogs->isEmpty()) {
            return 0;
        }

        $tz = SchoolTime::timezone();
        $affectedDates = [];
        $idsToLink = [];

        foreach ($unmappedLogs as $log) {
            // Confirm this mapping is the winning mapping for the log's device
            if ($log->biometric_device_id !== null) {
                $resolved = BiometricUserMapping::resolveForDevice((int) $log->biometric_device_id, $log->device_user_id);
                if (! $resolved || (int) $resolved->id !== (int) $mapping->id) {
                    continue;
                }
            }

            $idsToLink[] = $log->id;
            $affectedDates[$this->punchTime($log, $tz)->format('Y-m-d')] = true;
        }

        if ($idsToLink === []) {
            return 0;
        }

        BiometricRawLog::query()
            ->whereIn('id', $idsToLink)
            ->update([
                'teacher_id' => $teacher->id,
                'biometric_user_mapping_id' => $mapping->id,
                'processing_status' => 'pending',
            ]);

        $recalculated = 0;
        foreach (array_keys($affectedDates) as $dateStr) {
            if ($this->processTeacherDate($teacher, $dateStr, $force) !== null) {
                $recalculated++;
            }
        }

        return $recalculated;
    }

    /**
     * Re-evaluate a single teacher's attendance on a target date (e.g. after leave deletion):
     * 1) If raw punches exist, recalculate from punches.
     * 2) Otherwise apply holiday / leave / absent cutoff rules for this teacher only.
     */
    public function reEvaluateTeacherDate(
        Teacher $teacher,
        CarbonInterface|string $date,
        ?CarbonInterface $now = null
    ): ?Attendance {
        $processed = $this->processTeacherDate($teacher, $date);
        if ($processed !== null) {
            return $processed;
        }

        $tz = SchoolTime::timezone();
        $dateObj = $date instanceof CarbonInterface
            ? CarbonImmutable::instance($date)->setTimezone($tz)
            : CarbonImmutable::parse($date, $tz);
        $dateStr = $dateObj->format('Y-m-d');
        $currentNow = $now !== null
            ? CarbonImmutable::instance($now)->setTimezone($tz)
            : CarbonImmutable::now($tz);

        $existing = Attendance::query()
            ->where('person_type', 'teacher')
            ->where('person_id', $teacher->id)
            ->whereDate('attendance_date', $dateStr)
            ->first();

        if ($this->isManualProtected($existing) || $existing !== null) {
            return $existing;
        }

        $rule = $this->rules->resolve($teacher, $dateStr);

        if ($this->holidays->isHoliday($dateStr)) {
            return Attendance::query()->create([
                'person_type' => 'teacher',
                'person_id' => $teacher->id,
                'attendance_date' => $dateStr,
                'check_in_at' => null,
                'check_out_at' => null,
                'status' => 'holiday',
                'source' => 'system',
                'shift_id' => $rule['shift_id'],
            ]);
        }

        if (TeacherLeave::query()->where('teacher_id', $teacher->id)->whereDate('leave_date', $dateStr)->exists()) {
            return Attendance::query()->create([
                'person_type' => 'teacher',
                'person_id' => $teacher->id,
                'attendance_date' => $dateStr,
                'check_in_at' => null,
                'check_out_at' => null,
                'status' => 'leave',
                'source' => 'system',
                'shift_id' => $rule['shift_id'],
            ]);
        }

        if ($currentNow->greaterThan($rule['absent_cutoff_at'])) {
            return Attendance::query()->create([
                'person_type' => 'teacher',
                'person_id' => $teacher->id,
                'attendance_date' => $dateStr,
                'check_in_at' => null,
                'check_out_at' => null,
                'status' => 'absent',
                'source' => 'system',
                'shift_id' => $rule['shift_id'],
            ]);
        }

        return null;
    }

    /**
     * Daily finalizer for all active teachers on a target date:
     * 1) Holiday (weekly or custom) -> `holiday` (if no punch attendance exists)
     * 2) Approved/recorded teacher leave -> `leave` (if no punch attendance exists)
     * 3) Missing check-out past shift end when min_punches >= 2 -> `incomplete_punch`
     * 4) No attendance record past absent_cutoff_time -> `absent`
     *
     * @return array{holiday: int, leave: int, incomplete_punch: int, absent: int, skipped_manual: int}
     */
    public function finalizeDaily(CarbonInterface|string $date, ?CarbonInterface $now = null): array
    {
        $tz = SchoolTime::timezone();
        $dateObj = $date instanceof CarbonInterface
            ? CarbonImmutable::instance($date)->setTimezone($tz)
            : CarbonImmutable::parse($date, $tz);
        $dateStr = $dateObj->format('Y-m-d');
        $currentNow = $now !== null
            ? CarbonImmutable::instance($now)->setTimezone($tz)
            : CarbonImmutable::now($tz);

        $counts = [
            'holiday' => 0,
            'leave' => 0,
            'incomplete_punch' => 0,
            'absent' => 0,
            'skipped_manual' => 0,
        ];

        $isHoliday = $this->holidays->isHoliday($dateStr);

        $teachers = Teacher::query()
            ->attendanceTracked()
            ->with('attendanceShift')
            ->where('is_active', true)
            ->where('status', 'active')
            ->get();

        $existingByTeacher = Attendance::query()
            ->where('person_type', 'teacher')
            ->whereDate('attendance_date', $dateStr)
            ->whereIn('person_id', $teachers->pluck('id'))
            ->get()
            ->keyBy('person_id');

        $leavesByTeacher = TeacherLeave::query()
            ->whereDate('leave_date', $dateStr)
            ->whereIn('teacher_id', $teachers->pluck('id'))
            ->pluck('teacher_id')
            ->flip();

        foreach ($teachers as $teacher) {
            /** @var ?Attendance $existing */
            $existing = $existingByTeacher->get($teacher->id);

            if ($this->isManualProtected($existing)) {
                $counts['skipped_manual']++;
                continue;
            }

            $rule = $this->rules->resolve($teacher, $dateStr);

            // 1. Weekly or custom school holiday
            if ($isHoliday) {
                if (! $existing) {
                    Attendance::query()->create([
                        'person_type' => 'teacher',
                        'person_id' => $teacher->id,
                        'attendance_date' => $dateStr,
                        'check_in_at' => null,
                        'check_out_at' => null,
                        'status' => 'holiday',
                        'source' => 'system',
                        'shift_id' => $rule['shift_id'],
                    ]);
                    $counts['holiday']++;
                }
                continue;
            }

            // 2. Approved/recorded teacher leave
            if ($leavesByTeacher->has($teacher->id)) {
                if (! $existing) {
                    Attendance::query()->create([
                        'person_type' => 'teacher',
                        'person_id' => $teacher->id,
                        'attendance_date' => $dateStr,
                        'check_in_at' => null,
                        'check_out_at' => null,
                        'status' => 'leave',
                        'source' => 'system',
                        'shift_id' => $rule['shift_id'],
                    ]);
                    $counts['leave']++;
                } elseif (in_array($existing->status, ['absent', 'holiday'], true)) {
                    $existing->update([
                        'status' => 'leave',
                        'source' => 'system',
                        'shift_id' => $rule['shift_id'],
                    ]);
                    $counts['leave']++;
                }
                continue;
            }

            // 3. Incomplete punch (checked in, never checked out, min_punches >= 2, past shift end)
            if (
                $existing
                && $existing->check_in_at !== null
                && $existing->check_out_at === null
                && $rule['min_punches'] >= 2
                && $currentNow->greaterThanOrEqualTo($rule['shift_end_at'])
            ) {
                $existing->update([
                    'is_incomplete_punch' => true,
                    'status' => 'incomplete_punch',
                ]);
                $counts['incomplete_punch']++;
                continue;
            }

            // 4. Absent (no attendance record and current time past absent_cutoff_time)
            if (! $existing && $currentNow->greaterThan($rule['absent_cutoff_at'])) {
                Attendance::query()->create([
                    'person_type' => 'teacher',
                    'person_id' => $teacher->id,
                    'attendance_date' => $dateStr,
                    'check_in_at' => null,
                    'check_out_at' => null,
                    'status' => 'absent',
                    'source' => 'system',
                    'shift_id' => $rule['shift_id'],
                ]);
                $counts['absent']++;
            }
        }

        return $counts;
    }

    /**
     * Rapid-tap filtering in evaluation layer only (never mutates or deletes raw logs).
     *
     * @param Collection<int, BiometricRawLog> $rawLogs
     * @return Collection<int, BiometricRawLog>
     */
    private function filterRapidTaps(Collection $rawLogs, int $minGapSeconds, string $tz): Collection
    {
        if ($minGapSeconds <= 0) {
            return $rawLogs->values();
        }

        $kept = collect();
        $lastKeptTime = null;

        foreach ($rawLogs as $log) {
            $current = $this->punchTime($log, $tz);
            if ($lastKeptTime === null || ($current->getTimestamp() - $lastKeptTime->getTimestamp()) >= $minGapSeconds) {
                $kept->push($log);
                $lastKeptTime = $current;
            }
        }

        return $kept;
    }

    /**
     * @param Collection<int, BiometricRawLog> $keptLogs
     * @param array<string, mixed> $rule
     * @return array{0: ?CarbonImmutable, 1: ?CarbonImmutable, 2: bool}
     */
    private function resolveCheckInAndOut(Collection $keptLogs, array $rule, string $tz): array
    {
        $checkoutAfterAt = $rule['checkout_after_at'];
        $checkoutMinMinutes = (int) ($rule['checkout_min_minutes'] ?? 20);
        $allowsOut = static function (CarbonImmutable $first, CarbonImmutable $last) use ($checkoutMinMinutes, $checkoutAfterAt): bool {
            if (! $last->greaterThan($first)) {
                return false;
            }
            if ($checkoutMinMinutes > 0) {
                return ($last->getTimestamp() - $first->getTimestamp()) >= ($checkoutMinMinutes * 60);
            }

            return $checkoutAfterAt === null || $last->greaterThanOrEqualTo($checkoutAfterAt);
        };

        if ($rule['calculation_method'] === AttendanceRuleResolver::METHOD_FIRST_IN_LAST_OUT) {
            $first = $this->punchTime($keptLogs->first(), $tz);
            if ($keptLogs->count() < 2) {
                return [$first, null, false];
            }

            $last = $this->punchTime($keptLogs->last(), $tz);

            return [$first, $allowsOut($first, $last) ? $last : null, false];
        }

        // Default: punch_state_first_in_last_out
        $checkIns = collect();
        $checkOuts = collect();
        $unspecified = collect();

        foreach ($keptLogs as $log) {
            $category = ZktecoPayloadParser::classifyPunchState($log->punch_state);
            if ($category === ZktecoPayloadParser::STATE_CHECK_IN) {
                $checkIns->push($log);
            } elseif ($category === ZktecoPayloadParser::STATE_CHECK_OUT) {
                $checkOuts->push($log);
            } elseif ($category === ZktecoPayloadParser::STATE_UNSPECIFIED) {
                $unspecified->push($log);
            }
        }

        // Orphan Check-Out: explicit state 1 exists with no Check-In (or unspecified)
        if ($checkIns->isEmpty() && $unspecified->isEmpty() && $checkOuts->isNotEmpty()) {
            return [null, $this->punchTime($checkOuts->last(), $tz), true];
        }

        // Both explicit Check-In (0) and Check-Out (1) present
        if ($checkIns->isNotEmpty() && $checkOuts->isNotEmpty()) {
            $in = $this->punchTime($checkIns->first(), $tz);
            $out = $this->punchTime($checkOuts->last(), $tz);

            return [$in, $out->greaterThan($in) ? $out : null, false];
        }

        // Fallback when all primary punches are state 0 or unspecified (no explicit Check-Out)
        $fallbackPool = $checkIns->concat($unspecified)
            ->sortBy(fn (BiometricRawLog $l) => [$this->punchTime($l, $tz)->getTimestamp(), $l->id])
            ->values();

        if ($fallbackPool->isNotEmpty()) {
            $first = $this->punchTime($fallbackPool->first(), $tz);
            if ($fallbackPool->count() < 2) {
                return [$first, null, false];
            }

            $last = $this->punchTime($fallbackPool->last(), $tz);

            return [$first, $allowsOut($first, $last) ? $last : null, false];
        }

        // Edge case: only Break (2/3) or Overtime (4/5) punches with no Check-In/Out
        return [null, null, true];
    }

    /**
     * Sum paired interval durations (e.g., break_out -> break_in, or overtime_in -> overtime_out).
     *
     * @param Collection<int, BiometricRawLog> $keptLogs
     */
    private function calculatePairedDurationMinutes(
        Collection $keptLogs,
        string $startCategory,
        string $endCategory,
        string $tz
    ): int {
        $openStart = null;
        $totalMinutes = 0;

        foreach ($keptLogs as $log) {
            $cat = ZktecoPayloadParser::classifyPunchState($log->punch_state);
            $time = $this->punchTime($log, $tz);

            if ($cat === $startCategory && $openStart === null) {
                $openStart = $time;
            } elseif ($cat === $endCategory && $openStart !== null && $time->greaterThan($openStart)) {
                $totalMinutes += (int) floor(($time->getTimestamp() - $openStart->getTimestamp()) / 60);
                $openStart = null;
            }
        }

        return $totalMinutes;
    }

    private function isManualProtected(?Attendance $attendance): bool
    {
        return $attendance !== null
            && ($attendance->is_manual_override || $attendance->source === 'manual');
    }

    private function punchTime(BiometricRawLog $log, string $tz): CarbonImmutable
    {
        $raw = $log->getRawOriginal('punched_at');
        if (is_string($raw) && trim($raw) !== '') {
            return CarbonImmutable::parse($raw, $tz);
        }

        return CarbonImmutable::instance($log->punched_at)->setTimezone($tz);
    }
}
