<?php

declare(strict_types=1);

namespace App\Services\Scan;

/**
 * আইডি স্ক্যান করলে কে কী দেখতে পারবে, এক জায়গায়। বদলাতে চাইলে শুধু এই তালিকা বদলান।
 */
final class ScanAccess
{
    public const ALL = [
        'identity',      // নাম, ছবি, আইডি, অবস্থা
        'contact',       // অভিভাবক, ফোন, ঠিকানা, জন্মতারিখ
        'class',         // বর্তমান ক্লাস, সেকশন, রোল, গ্রুপ
        'admission',     // ভর্তির তারিখ
        'attendance',    // উপস্থিতি
        'results',       // আগের ও বর্তমান রেজাল্ট
        'history',       // ক্লাস/রোল/ভর্তির পূর্ণ ইতিহাস
        'dues_status',   // বকেয়া আছে কি না (হ্যাঁ/না)
        'dues_detail',   // বকেয়ার বিস্তারিত ও পরিমাণ
        'payments',      // পেমেন্টের ইতিহাস
        'collect_fee',   // হাতে বিল সংগ্রহ (এন্ট্রি)
    ];

    /**
     * @param  list<string>  $roles
     * @return list<string>
     */
    public static function sections(array $roles, bool $isClassHead = false, bool $isSubjectTeacher = false): array
    {
        $out = [];
        foreach (array_unique($roles) as $role) {
            $out = array_merge($out, match ($role) {
                'super_admin' => self::ALL,
                'principal' => array_diff(self::ALL, ['collect_fee']),
                'head_teacher' => ['identity', 'contact', 'class', 'admission', 'attendance', 'results', 'history', 'dues_status'],
                'accountant' => ['identity', 'class', 'dues_status', 'dues_detail', 'payments', 'collect_fee'],
                'attendance_scanner' => ['identity', 'class'],
                'teacher' => $isClassHead
                    ? ['identity', 'contact', 'class', 'admission', 'attendance', 'results', 'history', 'dues_status']
                    : ($isSubjectTeacher ? ['identity', 'contact', 'class', 'admission', 'attendance'] : ['identity', 'class', 'attendance']),
                default => [],
            });
        }

        return array_values(array_intersect(self::ALL, array_unique($out)));
    }
}
