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
                'kind' => 'custom',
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
}
