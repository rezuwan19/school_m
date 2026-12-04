<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class StudyGroupsSeeder extends Seeder
{
    public function run(): void
    {
        // মান admitcard-এর DEFAULT_PICKS / DEFAULT_OPTN থেকে: Main কয়টি, ৪র্থ সর্বোচ্চ কয়টি
        $groups = [
            ['SCIENCE', 'বিজ্ঞান', 1, 1],
            ['ARTS', 'মানবিক', 3, 1],
            ['COMMERCE', 'ব্যবসায় শিক্ষা', 3, 1],
        ];
        $now = now();
        foreach ($groups as [$name, $bn, $main, $max]) {
            DB::table('study_groups')->updateOrInsert(
                ['name' => $name],
                ['name_bn' => $bn, 'main_optional_count' => $main, 'max_fourth_count' => $max, 'created_at' => $now, 'updated_at' => $now]
            );
        }
    }
}
