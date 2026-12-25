<?php

namespace App\Services\Attendance;

use App\Models\SchoolHoliday;
use App\Models\Setting;
use DateTimeImmutable;

/**
 * সাপ্তাহিক ছুটি (যেমন শুক্রবার) এবং কাস্টম ছুটির দিন (যেমন ঈদ, বিজয় দিবস) পরিচালনা।
 */
class HolidayCalendar
{
    /** @var array<string, string> */
    public const WEEKDAYS = [
        'sun' => 'Sunday',
        'mon' => 'Monday',
        'tue' => 'Tuesday',
        'wed' => 'Wednesday',
        'thu' => 'Thursday',
        'fri' => 'Friday',
        'sat' => 'Saturday',
    ];

    /** @var array<string, string> */
    public const HOLIDAY_TYPES = [
        'government' => 'Govt. Mandatory',
        'vacation' => 'School Vacation',
        'exam_break' => 'Exam / Prep Break',
        'custom' => 'Special Holiday',
    ];

    /**
     * Fixed-date Bangladesh Government mandatory holidays (MM-DD => Title).
     *
     * @var array<string, string>
     */
    public const GOVERNMENT_PRESETS = [
        '02-21' => "Shaheed Day & Int'l Mother Language Day",
        '03-26' => 'Independence & National Day',
        '04-14' => 'Bengali New Year (Pohela Boishakh)',
        '05-01' => 'May Day',
        '08-05' => 'July Mass Uprising Day',
        '12-16' => 'Victory Day',
        '12-25' => 'Christmas Day',
    ];

    /** @return list<string> */
    public function weeklyDays(): array
    {
        $raw = (string) Setting::get('attendance.weekly_holidays', 'fri');
        $parts = array_filter(array_map(fn ($v) => strtolower(trim($v)), explode(',', $raw)));

        return array_values(array_intersect(array_keys(self::WEEKDAYS), $parts));
    }

    /** @param list<string> $days */
    public function setWeeklyDays(array $days): void
    {
        $clean = array_values(array_intersect(array_keys(self::WEEKDAYS), array_map('strtolower', $days)));
        Setting::set('attendance.weekly_holidays', implode(',', $clean));
    }

    /** @return ?array{is_holiday: true, kind: string, title: string, date: string} */
    public function forDate(string $date): ?array
    {
        $custom = SchoolHoliday::query()->where('holiday_date', $date)->first();
        if ($custom) {
            return [
                'is_holiday' => true,
                'kind' => $custom->type ?: 'custom',
                'title' => $custom->title,
                'date' => $date,
            ];
        }

        $dow = strtolower((new DateTimeImmutable($date))->format('D'));
        if (in_array($dow, $this->weeklyDays(), true)) {
            return [
                'is_holiday' => true,
                'kind' => 'weekly',
                'title' => 'Weekly Holiday (' . self::WEEKDAYS[$dow] . ')',
                'date' => $date,
            ];
        }

        return null;
    }

    public function isHoliday(string $date): bool
    {
        return $this->forDate($date) !== null;
    }

    /**
     * Batched calendar metadata for a date range (1 DB query for custom holidays + weekly holidays + half-day rules).
     *
     * @return array<string, array{
     *   date: string,
     *   dow: string,
     *   dow_label: string,
     *   is_holiday: bool,
     *   kind: ?string,
     *   title: ?string,
     *   is_half_day: bool,
     *   half_day_end: ?string
     * }>
     */
    public function forRange(string $startDate, string $endDate): array
    {
        $start = new DateTimeImmutable($startDate);
        $end = new DateTimeImmutable($endDate);
        if ($end < $start) {
            [$start, $end] = [$end, $start];
        }

        $startStr = $start->format('Y-m-d');
        $endStr = $end->format('Y-m-d');

        $customs = SchoolHoliday::query()
            ->whereBetween('holiday_date', [$startStr, $endStr])
            ->get()
            ->keyBy(fn ($h) => $h->holiday_date instanceof \DateTimeInterface
                ? $h->holiday_date->format('Y-m-d')
                : substr((string) $h->holiday_date, 0, 10));

        $weeklyDays = $this->weeklyDays();

        $rawHalfDay = Setting::get('attendance.half_day_weekday');
        $halfDayWeekday = strtolower(trim($rawHalfDay === null ? 'sat' : (string) $rawHalfDay));
        $rawHalfDayEnd = trim((string) Setting::get('attendance.half_day_end_time', '13:00'));
        $halfDayEnd = preg_match('/^\d{2}:\d{2}$/', $rawHalfDayEnd) ? $rawHalfDayEnd : '13:00';
        $hasHalfDayRule = $halfDayWeekday !== '' && array_key_exists($halfDayWeekday, self::WEEKDAYS);

        $map = [];
        $cur = $start;
        while ($cur <= $end) {
            $dStr = $cur->format('Y-m-d');
            $dow = strtolower($cur->format('D'));
            $dowLabel = self::WEEKDAYS[$dow] ?? ucfirst($dow);

            $custom = $customs->get($dStr);
            $isHoliday = false;
            $kind = null;
            $title = null;

            if ($custom) {
                $isHoliday = true;
                $kind = $custom->type ?: 'custom';
                $title = (string) $custom->title;
            } elseif (in_array($dow, $weeklyDays, true)) {
                $isHoliday = true;
                $kind = 'weekly';
                $title = 'Weekly Holiday (' . $dowLabel . ')';
            }

            $isHalfDay = ! $isHoliday && $hasHalfDayRule && $dow === $halfDayWeekday;

            $map[$dStr] = [
                'date' => $dStr,
                'dow' => $dow,
                'dow_label' => $dowLabel,
                'is_holiday' => $isHoliday,
                'kind' => $kind,
                'title' => $title,
                'is_half_day' => $isHalfDay,
                'half_day_end' => $isHalfDay ? $halfDayEnd : null,
            ];

            $cur = $cur->modify('+1 day');
        }

        return $map;
    }

    /**
     * Load fixed Bangladesh Government mandatory holidays for a given calendar year.
     */
    public function seedGovernmentHolidays(int $year, ?int $userId = null): int
    {
        $added = 0;
        foreach (self::GOVERNMENT_PRESETS as $mmdd => $title) {
            $date = sprintf('%04d-%s', $year, $mmdd);
            $existing = SchoolHoliday::query()->where('holiday_date', $date)->first();
            if (! $existing) {
                SchoolHoliday::create([
                    'holiday_date' => $date,
                    'title' => $title,
                    'type' => 'government',
                    'created_by' => $userId,
                ]);
                $added++;
            }
        }

        return $added;
    }

    /**
     * Add a single date or multi-day holiday range (max 90 days per entry).
     */
    public function addDateRange(string $startDate, ?string $endDate, string $title, string $type = 'custom', ?int $userId = null): int
    {
        $start = new DateTimeImmutable($startDate);
        $end = $endDate ? new DateTimeImmutable($endDate) : $start;
        if ($end < $start) {
            [$start, $end] = [$end, $start];
        }

        $safeType = array_key_exists($type, self::HOLIDAY_TYPES) ? $type : 'custom';
        $count = 0;
        $cur = $start;
        while ($cur <= $end && $count < 90) {
            SchoolHoliday::updateOrCreate(
                ['holiday_date' => $cur->format('Y-m-d')],
                ['title' => $title, 'type' => $safeType, 'created_by' => $userId]
            );
            $count++;
            $cur = $cur->modify('+1 day');
        }

        return $count;
    }
}
