<?php

declare(strict_types=1);

namespace App\Services\Fees;

use DateTimeImmutable;

/**
 * ইনভয়েসের হিসাব (ডাটাবেসে নির্ভর করে না)।
 * দেরির ফি জমা (late_fee_charged) হয় পেমেন্ট/ওয়েভারের সময়; পুরো পরিশোধের পর আর বাড়ে না।
 */
final class InvoiceBalance
{
    public static function lateFee(FeeRule $rule, string $dueDate, string $asOf): float
    {
        if ($rule->type === 'none' || $rule->amount <= 0) {
            return 0.0;
        }
        $diff = (new DateTimeImmutable($dueDate))->diff(new DateTimeImmutable($asOf));
        $days = ($diff->invert ? -$diff->days : $diff->days) - $rule->graceDays;
        if ($days <= 0) {
            return 0.0;
        }
        $fee = $rule->type === 'per_day' ? $rule->amount * $days : $rule->amount;
        if ($rule->cap > 0) {
            $fee = min($fee, $rule->cap);
        }

        return round($fee, 2);
    }

    /** @return array{late_fee: float, total: float, paid: float, waived: float, due: float, status: string, overdue: bool} */
    public static function summarize(
        float $amount,
        string $dueDate,
        float $storedLate,
        float $paid,
        float $waived,
        string $asOf,
        FeeRule $rule
    ): array {
        $eps = 0.005;
        $settled = $paid + $waived + $eps >= $amount + $storedLate;
        $late = $settled ? $storedLate : max($storedLate, self::lateFee($rule, $dueDate, $asOf));
        $total = $amount + $late;
        $due = max(0.0, round($total - $paid - $waived, 2));

        return [
            'late_fee' => round($late, 2),
            'total' => round($total, 2),
            'paid' => round($paid, 2),
            'waived' => round($waived, 2),
            'due' => $due,
            'status' => $due <= $eps ? 'paid' : ($paid > 0 ? 'partial' : 'unpaid'),
            'overdue' => $due > $eps && $asOf > $dueDate,
        ];
    }
}
