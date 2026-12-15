<?php

namespace App\Services\Biometric;

use App\Models\AttendanceShift;
use App\Models\Setting;
use App\Models\Teacher;
use App\Support\SchoolTime;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

class AttendanceRuleResolver
{
    public const METHOD_PUNCH_STATE = 'punch_state_first_in_last_out';
    public const METHOD_FIRST_IN_LAST_OUT = 'first_in_last_out';

    /** @var array<string, string> */
    public const DEFAULT_GLOBAL_SETTINGS = [
        'attendance.end_time' => '16:00',
        'attendance.checkout_min_minutes' => '20',
        'attendance.early_leave_minutes' => '15',
        'attendance.absent_cutoff_time' => '12:00',
        'attendance.min_punches' => '2',
        'attendance.half_day_minutes' => '0',
        'attendance.calculation_method' => self::METHOD_PUNCH_STATE,
        'attendance.device_offline_minutes' => '10',
    ];

    /**
     * Seed missing biometric attendance global defaults without overwriting existing values.
     */
    public function seedDefaultSettings(): void
    {
        foreach (self::DEFAULT_GLOBAL_SETTINGS as $key => $defaultValue) {
            if (Setting::get($key) === null) {
                Setting::put($key, $defaultValue);
            }
        }
    }

    /**
     * Resolve effective attendance rules for a teacher on a given date using strict 3-tier precedence:
     * 1) Teacher-specific active shift (teachers.attendance_shift_id)
     * 2) School default active shift (attendance_shifts.is_default = true)
     * 3) Global app_settings fallback
     *
     * Every nullable shift column falls through tier-by-tier until a non-null value is found.
     *
     * @return array{
     *     date: string,
     *     timezone: string,
     *     shift_id: ?int,
     *     shift_name: string,
     *     tier: string,
     *     start_time: string,
     *     end_time: string,
     *     late_after_minutes: int,
     *     early_leave_threshold_minutes: int,
     *     absent_cutoff_time: string,
     *     checkout_after: string,
     *     min_punches: int,
     *     half_day_minutes: int,
     *     min_gap_seconds: int,
     *     calculation_method: string,
     *     is_overnight: bool,
     *     shift_start_at: CarbonImmutable,
     *     shift_end_at: CarbonImmutable,
     *     late_cutoff_at: CarbonImmutable,
     *     early_leave_cutoff_at: CarbonImmutable,
     *     absent_cutoff_at: CarbonImmutable,
     *     checkout_after_at: ?CarbonImmutable
     * }
     */
    public function resolve(Teacher $teacher, CarbonInterface|string $date): array
    {
        $tz = SchoolTime::timezone();
        $dateObj = $date instanceof CarbonInterface
            ? CarbonImmutable::instance($date)->setTimezone($tz)
            : CarbonImmutable::parse($date, $tz);
        $dateStr = $dateObj->format('Y-m-d');

        $teacherShift = null;
        if ($teacher->attendance_shift_id) {
            $loaded = $teacher->relationLoaded('attendanceShift')
                ? $teacher->attendanceShift
                : AttendanceShift::query()->find($teacher->attendance_shift_id);

            if ($loaded && $loaded->is_active) {
                $teacherShift = $loaded;
            }
        }

        $defaultShift = AttendanceShift::query()
            ->where('is_default', true)
            ->where('is_active', true)
            ->orderBy('id')
            ->first();

        $tier = $teacherShift
            ? 'teacher_shift'
            : ($defaultShift ? 'default_shift' : 'global_settings');

        $startTime = $this->firstNonEmpty([
            $teacherShift?->start_time,
            $defaultShift?->start_time,
            Setting::get('attendance.teacher_start_time'),
            Setting::get('attendance.start_time', '08:00'),
        ], '08:00');

        $endTime = $this->firstNonEmpty([
            $teacherShift?->end_time,
            $defaultShift?->end_time,
            Setting::get('attendance.end_time', '16:00'),
        ], '16:00');

        // Apply configured weekly half-day closing time (e.g. Saturday half-day -> 13:00)
        $isScheduledHalfDay = false;
        $halfDayWeekday = strtolower(trim((string) Setting::get('attendance.half_day_weekday', '')));
        $halfDayEndTime = trim((string) Setting::get('attendance.half_day_end_time', ''));
        if ($halfDayWeekday !== '' && strtolower($dateObj->format('D')) === $halfDayWeekday && preg_match('/^\d{2}:\d{2}$/', $halfDayEndTime)) {
            $endTime = $halfDayEndTime;
            $isScheduledHalfDay = true;
        }

        $lateAfterMinutes = max(0, (int) $this->firstNotNull([
            $teacherShift?->late_after_minutes,
            $defaultShift?->late_after_minutes,
            Setting::get('attendance.late_after_minutes', '10'),
        ], 10));

        $earlyLeaveThreshold = max(0, (int) $this->firstNotNull([
            $teacherShift?->early_leave_threshold_minutes,
            $defaultShift?->early_leave_threshold_minutes,
            Setting::get('attendance.early_leave_minutes', self::DEFAULT_GLOBAL_SETTINGS['attendance.early_leave_minutes']),
        ], 15));

        $absentCutoffTime = $this->firstNonEmpty([
            $teacherShift?->absent_cutoff_time,
            $defaultShift?->absent_cutoff_time,
            Setting::get('attendance.absent_cutoff_time', self::DEFAULT_GLOBAL_SETTINGS['attendance.absent_cutoff_time']),
        ], '12:00');

        $minPunches = max(1, (int) $this->firstNotNull([
            $teacherShift?->min_punches,
            $defaultShift?->min_punches,
            Setting::get('attendance.min_punches', self::DEFAULT_GLOBAL_SETTINGS['attendance.min_punches']),
        ], 2));

        $halfDayMinutes = max(0, (int) $this->firstNotNull([
            $teacherShift?->half_day_minutes,
            $defaultShift?->half_day_minutes,
            Setting::get('attendance.half_day_minutes', self::DEFAULT_GLOBAL_SETTINGS['attendance.half_day_minutes']),
        ], 0));

        $calculationMethod = $this->firstNonEmpty([
            $teacherShift?->calculation_method,
            $defaultShift?->calculation_method,
            Setting::get('attendance.calculation_method', self::DEFAULT_GLOBAL_SETTINGS['attendance.calculation_method']),
        ], self::METHOD_PUNCH_STATE);

        if (! in_array($calculationMethod, [self::METHOD_PUNCH_STATE, self::METHOD_FIRST_IN_LAST_OUT], true)) {
            $calculationMethod = self::METHOD_PUNCH_STATE;
        }

        $checkoutAfter = trim((string) Setting::get('attendance.checkout_after', '12:00'));
        $checkoutMinMinutes = max(0, (int) Setting::get('attendance.checkout_min_minutes', '20'));
        $minGapSeconds = max(0, (int) Setting::get('attendance.min_gap_seconds', '60'));
        $isOvernight = (bool) ($teacherShift?->is_overnight ?? $defaultShift?->is_overnight ?? false);

        $shiftStartAt = CarbonImmutable::parse("{$dateStr} {$startTime}:00", $tz);
        $shiftEndAt = CarbonImmutable::parse("{$dateStr} {$endTime}:00", $tz);
        if ($isOvernight && $shiftEndAt->lessThanOrEqualTo($shiftStartAt)) {
            $shiftEndAt = $shiftEndAt->addDay();
        }

        $lateCutoffAt = $shiftStartAt->addMinutes($lateAfterMinutes);
        $earlyLeaveCutoffAt = $shiftEndAt->subMinutes($earlyLeaveThreshold);
        $absentCutoffAt = CarbonImmutable::parse("{$dateStr} {$absentCutoffTime}:00", $tz);
        $checkoutAfterAt = $checkoutAfter !== ''
            ? CarbonImmutable::parse("{$dateStr} {$checkoutAfter}:00", $tz)
            : null;

        return [
            'date' => $dateStr,
            'timezone' => $tz,
            'shift_id' => $teacherShift?->id ?? $defaultShift?->id,
            'shift_name' => $teacherShift?->name ?? $defaultShift?->name ?? 'Global Default',
            'tier' => $tier,
            'start_time' => $startTime,
            'end_time' => $endTime,
            'late_after_minutes' => $lateAfterMinutes,
            'early_leave_threshold_minutes' => $earlyLeaveThreshold,
            'absent_cutoff_time' => $absentCutoffTime,
            'checkout_after' => $checkoutAfter,
            'checkout_min_minutes' => $checkoutMinMinutes,
            'min_punches' => $minPunches,
            'half_day_minutes' => $halfDayMinutes,
            'min_gap_seconds' => $minGapSeconds,
            'calculation_method' => $calculationMethod,
            'is_overnight' => $isOvernight,
            'is_scheduled_half_day' => $isScheduledHalfDay,
            'shift_start_at' => $shiftStartAt,
            'shift_end_at' => $shiftEndAt,
            'late_cutoff_at' => $lateCutoffAt,
            'early_leave_cutoff_at' => $earlyLeaveCutoffAt,
            'absent_cutoff_at' => $absentCutoffAt,
            'checkout_after_at' => $checkoutAfterAt,
        ];
    }

    /**
     * @param array<int, mixed> $candidates
     */
    private function firstNotNull(array $candidates, mixed $fallback): mixed
    {
        foreach ($candidates as $value) {
            if ($value !== null && $value !== '') {
                return $value;
            }
        }

        return $fallback;
    }

    /**
     * @param array<int, ?string> $candidates
     */
    private function firstNonEmpty(array $candidates, string $fallback): string
    {
        foreach ($candidates as $value) {
            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return $fallback;
    }
}
