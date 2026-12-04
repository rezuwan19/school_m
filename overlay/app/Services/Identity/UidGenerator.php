<?php

declare(strict_types=1);

namespace App\Services\Identity;

/**
 * স্থায়ী আইডি: প্রিফিক্স + ৬ অঙ্কের ক্রম + ১ অঙ্কের চেক ডিজিট (Luhn)।
 * উদাহরণ: S0001237 (শিক্ষার্থী), T0000425 (টিচার)। বারকোডে ও হাতে টাইপ করা আইডির ভুল ধরতে চেক ডিজিট কাজ করে।
 */
final class UidGenerator
{
    public const PREFIXES = ['S' => 'student', 'T' => 'teacher'];

    public static function checkDigit(string $digits): int
    {
        $sum = 0;
        $double = true;
        for ($i = strlen($digits) - 1; $i >= 0; $i--) {
            $d = (int) $digits[$i];
            if ($double) {
                $d *= 2;
                if ($d > 9) {
                    $d -= 9;
                }
            }
            $sum += $d;
            $double = ! $double;
        }

        return (10 - $sum % 10) % 10;
    }

    public static function format(string $prefix, int $number): string
    {
        $digits = str_pad((string) $number, 6, '0', STR_PAD_LEFT);

        return $prefix . $digits . self::checkDigit($digits);
    }

    /** স্ক্যানার/টাইপের বাড়তি স্পেস, ড্যাশ ও ছোট হাতের অক্ষর ঠিক করে */
    public static function normalize(string $input): string
    {
        return strtoupper((string) preg_replace('/[\s\-]+/', '', trim($input)));
    }

    /** @return array{uid: string, prefix: string, type: string, number: int}|null  অবৈধ হলে null */
    public static function parse(string $input): ?array
    {
        $uid = self::normalize($input);
        if (! preg_match('/^([A-Z])(\d{7,})$/', $uid, $m) || ! isset(self::PREFIXES[$m[1]])) {
            return null;
        }
        $digits = substr($m[2], 0, -1);
        if ((int) substr($m[2], -1) !== self::checkDigit($digits)) {
            return null;
        }

        return ['uid' => $uid, 'prefix' => $m[1], 'type' => self::PREFIXES[$m[1]], 'number' => (int) $digits];
    }

    public static function isValid(string $input): bool
    {
        return self::parse($input) !== null;
    }
}
