<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class BdClassesSeeder extends Seeder
{
    public function run(): void
    {
        $bn = ['প্রথম', 'দ্বিতীয়', 'তৃতীয়', 'চতুর্থ', 'পঞ্চম', 'ষষ্ঠ', 'সপ্তম', 'অষ্টম', 'নবম', 'দশম'];
        $now = now();

        // KG (numeric_level 0): স্কুলের গঠন KG থেকে ১০ম শ্রেণি
        DB::table('school_classes')->updateOrInsert(
            ['name' => 'KG'],
            ['name_bn' => 'কেজি', 'numeric_level' => 0, 'created_at' => $now, 'updated_at' => $now]
        );
        $kgId = DB::table('school_classes')->where('name', 'KG')->value('id');
        DB::table('sections')->updateOrInsert(['school_class_id' => $kgId, 'name' => 'A'], ['created_at' => $now, 'updated_at' => $now]);

        foreach ($bn as $i => $label) {
            $level = $i + 1;

            DB::table('school_classes')->updateOrInsert(
                ['name' => "Class {$level}"],
                ['name_bn' => "{$label} শ্রেণি", 'numeric_level' => $level, 'created_at' => $now, 'updated_at' => $now]
            );

            $classId = DB::table('school_classes')->where('name', "Class {$level}")->value('id');

            // প্রতিটি ক্লাসে ডিফল্ট একটি সেকশন
            DB::table('sections')->updateOrInsert(
                ['school_class_id' => $classId, 'name' => 'A'],
                ['created_at' => $now, 'updated_at' => $now]
            );
        }
    }
}
