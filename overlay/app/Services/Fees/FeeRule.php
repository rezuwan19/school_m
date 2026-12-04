<?php

declare(strict_types=1);

namespace App\Services\Fees;

final class FeeRule
{
    public function __construct(
        public string $type = 'none',   // none | flat | per_day
        public float $amount = 0.0,     // flat হলে একবারের ফি, per_day হলে দৈনিক ফি
        public int $graceDays = 0,      // নির্ধারিত তারিখের পর কয়দিন ছাড়
        public float $cap = 0.0,        // সর্বোচ্চ দেরির ফি (0 = সীমাহীন)
    ) {
    }
}
