<?php

namespace App\Services\Identity;

use Illuminate\Support\Facades\DB;

/** একবার দেওয়া ক্রম নম্বর আর কখনো ফেরত আসে না। */
final class UidSequence
{
    public static function next(string $prefix): int
    {
        return DB::transaction(function () use ($prefix) {
            $row = DB::table('uid_sequences')->where('prefix', $prefix)->lockForUpdate()->first();
            $n = $row ? ((int) $row->last_number) + 1 : 1;
            if ($row) {
                DB::table('uid_sequences')->where('prefix', $prefix)->update(['last_number' => $n, 'updated_at' => now()]);
            } else {
                DB::table('uid_sequences')->insert(['prefix' => $prefix, 'last_number' => $n, 'created_at' => now(), 'updated_at' => now()]);
            }

            return $n;
        });
    }

    public static function nextUid(string $prefix): string
    {
        return UidGenerator::format($prefix, self::next($prefix));
    }
}
