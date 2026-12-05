<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** শুধু যে সেটিং আগে নেই সেগুলো বসায় (আপনার বদলানো মান নষ্ট করে না) */
class SchoolSettingsSeeder extends Seeder
{
    public function run(): void
    {
        $defaults = [
            'school.name' => 'Demo High School',
            'school.timezone' => 'Asia/Dhaka',
            'school.time_format' => '12h',
            'attendance.start_time' => '08:00', 'attendance.late_after_minutes' => '10',
            'attendance.checkout_after' => '12:00', 'attendance.min_gap_seconds' => '60',
            'attendance.weekly_holidays' => 'fri',
            'fees.late_fee_type' => 'flat', 'fees.late_fee_amount' => '50', 'fees.late_grace_days' => '0', 'fees.late_fee_cap' => '0',
            'fees.monthly_due_day' => '10', 'fees.admission_due_days' => '7',
        ];
        $now = now();
        foreach ($defaults as $k => $v) {
            if (! DB::table('app_settings')->where('key', $k)->exists()) {
                DB::table('app_settings')->insert(['key' => $k, 'value' => $v, 'created_at' => $now, 'updated_at' => $now]);
            }
        }
    }
}
