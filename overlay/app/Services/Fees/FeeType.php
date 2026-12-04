<?php

declare(strict_types=1);

namespace App\Services\Fees;

/** ফির ধরন। দেরির ফি (late fee) শুধু মাসিক স্কুল বেতনে লাগে (স্কুলের নিয়ম)। */
final class FeeType
{
    public const MONTHLY = 'monthly';
    public const COACHING = 'coaching';
    public const ADMISSION = 'admission';
    public const EXAM = 'exam';
    public const SESSION = 'session';
    public const OTHER = 'other';

    /** ক্লাসভিত্তিক তালিকায় যেগুলোর টাকা সংরক্ষণ অনুমোদিত */
    public const STRUCTURED = [self::MONTHLY, self::COACHING, self::ADMISSION, self::EXAM, self::SESSION];

    /** ফি স্ট্রাকচার UI-তে যেগুলো দেখানো হয় (পরীক্ষার ফি পরীক্ষা তৈরির সময় বসানো হয়) */
    public const UI_STRUCTURED = [self::MONTHLY, self::COACHING, self::SESSION, self::ADMISSION];

    /** যে ধরনে দেরির ফি প্রযোজ্য */
    public const LATE_FEE_TYPES = [self::MONTHLY];

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::MONTHLY => 'Monthly tuition',
            self::COACHING => 'Coaching fee',
            self::ADMISSION => 'Admission fee',
            self::EXAM => 'Exam fee',
            self::SESSION => 'Session charge',
            self::OTHER => 'Other',
        ];
    }

    /** @return array<string, string> */
    public static function structureLabels(): array
    {
        return [
            self::MONTHLY => 'School / Class fee',
            self::COACHING => 'Coaching fee',
            self::SESSION => 'Session fee',
            self::ADMISSION => 'Admission fee',
        ];
    }

    public static function label(?string $type): string
    {
        return self::labels()[$type ?? self::OTHER] ?? ucfirst((string) $type);
    }

    public static function isValid(string $type): bool
    {
        return array_key_exists($type, self::labels());
    }

    public static function hasLateFee(?string $type): bool
    {
        return in_array($type, self::LATE_FEE_TYPES, true);
    }
}
