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
