<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class GradingSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();

        // বাংলাদেশ বোর্ডের গ্রেড স্কেল (admitcard-এর মতোই; পরে সেটিংস থেকে বদলানো যাবে)
        foreach ([[80, 'A+', 5], [70, 'A', 4], [60, 'A-', 3.5], [50, 'B', 3], [40, 'C', 2], [33, 'D', 1], [0, 'F', 0]] as [$min, $g, $p]) {
            DB::table('grade_scales')->updateOrInsert(
                ['min_percent' => $min],
                ['grade' => $g, 'point' => $p, 'created_at' => $now, 'updated_at' => $now]
            );
        }

        // ফলাফলের ডিফল্ট নিয়ম (ResultRules::fromArray-এর কী এর সাথে মেলে)
        $rules = [
            'result.pass_pct' => '33', 'result.part_pass' => '1', 'result.pair_each' => '1',
            'result.fourth_base' => '2', 'result.gpa_cap' => '5', 'result.assess_in_gpa' => '0',
            'result.fourth_fail_fails' => '0', 'result.gpa_round' => 'round',
            'result.search_key' => 'reg', // reg = রেজিস্ট্রেশন নম্বর, dob = জন্মতারিখ
        ];
        foreach ($rules as $k => $v) {
            DB::table('app_settings')->updateOrInsert(
                ['key' => $k],
                ['value' => $v, 'created_at' => $now, 'updated_at' => $now]
            );
        }
    }
}
