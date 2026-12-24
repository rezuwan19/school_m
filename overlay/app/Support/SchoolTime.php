<?php

namespace App\Support;

use App\Models\Setting;
use Carbon\CarbonImmutable;
use DateTimeInterface;

class SchoolTime
{
    public const TIMEZONES = [
        'Asia/Dhaka' => 'Asia/Dhaka (UTC+06:00 — Bangladesh Standard Time)',
        'Asia/Kolkata' => 'Asia/Kolkata (UTC+05:30)',
        'Asia/Dubai' => 'Asia/Dubai (UTC+04:00)',
        'Asia/Riyadh' => 'Asia/Riyadh (UTC+03:00)',
        'Europe/London' => 'Europe/London (UTC+00:00 / BST)',
        'UTC' => 'UTC (UTC+00:00)',
    ];

    public const FORMATS = [
        '12h' => '12-Hour System (e.g. 08:00 AM / 01:30 PM)',
        '24h' => '24-Hour System (e.g. 08:00 / 13:30)',
    ];

    public static function timezone(): string
    {
        try {
            $tz = trim((string) Setting::get('school.timezone', 'Asia/Dhaka'));
        } catch (\Throwable) {
            $tz = 'Asia/Dhaka';
        }

        return in_array($tz, timezone_identifiers_list(), true) ? $tz : 'Asia/Dhaka';
    }

    public static function is12Hour(): bool
    {
        try {
            $fmt = (string) Setting::get('school.time_format', '12h');
        } catch (\Throwable) {
            $fmt = '12h';
        }

        return $fmt !== '24h';
    }

    /**
     * Format a DateTimeInterface or "HH:MM" / "YYYY-MM-DD HH:MM:SS" string into 12h (h:i A) or 24h (H:i).
     */
    public static function fmt(DateTimeInterface|string|null $value, string $fallback = '-'): string
    {
        if ($value === null || $value === '' || $value === '-') {
            return $fallback;
        }

        $pattern = self::is12Hour() ? 'h:i A' : 'H:i';

        try {
            if ($value instanceof DateTimeInterface) {
                return CarbonImmutable::instance($value)->setTimezone(self::timezone())->format($pattern);
            }

            $str = trim($value);
            if (preg_match('/^\d{1,2}:\d{2}(:\d{2})?$/', $str)) {
                $dt = CarbonImmutable::createFromFormat(strlen($str) > 5 ? 'H:i:s' : 'H:i', $str, self::timezone());

                return $dt ? $dt->format($pattern) : $str;
            }

            return CarbonImmutable::parse($str, self::timezone())->format($pattern);
        } catch (\Throwable) {
            return is_string($value) ? $value : $fallback;
        }
    }

    /**
     * Format a full Date + Time value in the school timezone (default 12h: "24 Dec 2026, 05:10 PM").
     */
    public static function fmtDateTime(DateTimeInterface|string|null $value, bool $withSeconds = false, string $fallback = '-'): string
    {
        if ($value === null || $value === '' || $value === '-') {
            return $fallback;
        }

        $timePart = self::is12Hour()
            ? ($withSeconds ? 'h:i:s A' : 'h:i A')
            : ($withSeconds ? 'H:i:s' : 'H:i');
        $pattern = 'd M Y, ' . $timePart;

        try {
            if ($value instanceof DateTimeInterface) {
                return CarbonImmutable::instance($value)->setTimezone(self::timezone())->format($pattern);
            }

            return CarbonImmutable::parse(trim($value), self::timezone())->format($pattern);
        } catch (\Throwable) {
            return is_string($value) ? $value : $fallback;
        }
    }

    /**
     * Normalize either 24h ("13:30") or 12h ("01:30 PM", "8:05 a.m.") input to canonical "HH:MM".
     */
    public static function to24h(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }
        $clean = trim($raw);
        if ($clean === '') {
            return '';
        }
        if (preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $clean)) {
            return $clean;
        }

        $normalized = preg_replace('/\b(a|p)\.?\s*m\.?\b/i', '$1M', $clean) ?? $clean;
        try {
            $dt = CarbonImmutable::parse($normalized, self::timezone());

            return $dt->format('H:i');
        } catch (\Throwable) {
            return null;
        }
    }
}
