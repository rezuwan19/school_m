<?php

declare(strict_types=1);

namespace App\Services\Results;

/**
 * ফলাফলের নিয়ম। admitcard v2.4.1-এর RULE_DEFAULTS থেকে পোর্ট করা।
 */
final class ResultRules
{
    public function __construct(
        public float $passPct = 33.0,          // পাস নম্বর (%)
        public bool $partPass = true,          // CQ/MCQ/ব্যবহারিক প্রতিটি অংশে আলাদা পাস
        public bool $pairEach = true,          // বাংলা ১ম+২য় (pair) এর প্রতিটি পত্রে পাস লাগবে কি না
        public float $fourthBase = 2.0,        // ৪র্থ বিষয়ের বোনাস: GP এর ওপরে যা পাবে
        public float $gpaCap = 5.0,            // GPA এর সর্বোচ্চ সীমা
        public bool $assessInGpa = false,      // ধারাবাহিক মূল্যায়ন GPA-তে গণনা হবে কি না
        public bool $fourthFailFails = false,  // ৪র্থ বিষয়ে ফেল করলে মোট ফল ফেল কি না
        public string $gpaRound = 'round',     // 'round' | 'trunc'
    ) {
    }

    /** @param array<string, mixed> $a snake_case কী (পুরনো সিস্টেমের মতো) */
    public static function fromArray(array $a): self
    {
        $d = new self();

        return new self(
            passPct: (float) ($a['pass_pct'] ?? $d->passPct),
            partPass: (bool) ($a['part_pass'] ?? $d->partPass),
            pairEach: (bool) ($a['pair_each'] ?? $d->pairEach),
            fourthBase: (float) ($a['fourth_base'] ?? $d->fourthBase),
            gpaCap: (float) ($a['gpa_cap'] ?? $d->gpaCap),
            assessInGpa: (bool) ($a['assess_in_gpa'] ?? $d->assessInGpa),
            fourthFailFails: (bool) ($a['fourth_fail_fails'] ?? $d->fourthFailFails),
            gpaRound: ($a['gpa_round'] ?? $d->gpaRound) === 'trunc' ? 'trunc' : 'round',
        );
    }
}
