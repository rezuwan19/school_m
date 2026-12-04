<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * নমুনা বিষয়-তালিকা: admitcard v2.4.1-এর "sample subjects" থেকে হুবহু নেওয়া (কোড, গ্রুপ, ধরন, পূর্ণমান)।
 * এগুলো নমুনা মাত্র। আপনার স্কুলের বিষয়/গ্রুপ অনুযায়ী যাচাই করে বদলে নিন।
 * (পূর্ণমান = [CQ, MCQ, ব্যবহারিক])
 */
class BdSecondarySubjectsSeeder extends Seeder
{
    public function run(): void
    {
        $groups = DB::table('study_groups')->pluck('id', 'name');
        $now = now();

        // [কোড, নাম, গ্রুপ (null = সব), ধরন, pair, [CQ, MCQ, PR]]
        $rows = [
            ['101', 'BANGLA - I', null, 'mandatory', 'BANGLA', [70, 30, 0]],
            ['102', 'BANGLA - II', null, 'mandatory', 'BANGLA', [70, 30, 0]],
            ['107', 'ENGLISH - I', null, 'mandatory', 'ENGLISH', [100, 0, 0]],
            ['108', 'ENGLISH - II', null, 'mandatory', 'ENGLISH', [100, 0, 0]],
            ['109', 'MATH.', null, 'mandatory', null, [70, 30, 0]],
            ['154', 'INF.&COMM.TEC', null, 'mandatory', null, [0, 25, 25]],
            ['111', 'IS. AND M.E.', null, 'mandatory', null, [70, 30, 0]],
            ['136', 'PHYSICS', 'SCIENCE', 'mandatory', null, [50, 25, 25]],
            ['137', 'CHEMISTRY', 'SCIENCE', 'mandatory', null, [50, 25, 25]],
            ['150', 'B.G. STUDIES', null, 'mandatory', null, [70, 30, 0]],
            ['138', 'BIOLOGY', 'SCIENCE', 'choice', null, [50, 25, 25]],
            ['126', 'HIGHER MATH', 'SCIENCE', 'choice', null, [70, 30, 0]],
            ['134', 'AGRICULTURE STUDIES', 'SCIENCE', 'choice', null, [50, 25, 25]],
            ['147', 'PE., H&SPORTS', null, 'assess', null, [100, 0, 0]],
            ['156', 'CAREER EDUCA.', null, 'assess', null, [50, 0, 0]],
        ];

        foreach ($rows as [$code, $name, $group, $kind, $pair, [$cq, $mcq, $pr]]) {
            DB::table('subjects')->updateOrInsert(
                ['code' => $code],
                [
                    'name' => $name, 'study_group_id' => $group ? $groups[$group] : null, 'kind' => $kind,
                    'pair_key' => $pair, 'board_cq' => $cq, 'board_mcq' => $mcq, 'board_practical' => $pr,
                    'created_at' => $now, 'updated_at' => $now,
                ]
            );
        }
    }
}
