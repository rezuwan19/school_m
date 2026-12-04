<?php

namespace Tests\Unit;

use App\Services\Fees\FeeRule;
use App\Services\Fees\InvoiceBalance;
use PHPUnit\Framework\TestCase;

class InvoiceBalanceTest extends TestCase
{
    public function test_no_late_fee_before_or_on_due_date_and_within_grace(): void
    {
        $r = new FeeRule('flat', 50, 3);
        $this->assertSame(0.0, InvoiceBalance::lateFee($r, '2026-11-10', '2026-11-05'));
        $this->assertSame(0.0, InvoiceBalance::lateFee($r, '2026-11-10', '2026-11-10'));
        $this->assertSame(0.0, InvoiceBalance::lateFee($r, '2026-11-10', '2026-11-13'));   // গ্রেস শেষ দিন
        $this->assertSame(50.0, InvoiceBalance::lateFee($r, '2026-11-10', '2026-11-14'));
    }

    public function test_per_day_with_cap(): void
    {
        $r = new FeeRule('per_day', 5, 0, 30);
        $this->assertSame(15.0, InvoiceBalance::lateFee($r, '2026-11-10', '2026-11-13'));
        $this->assertSame(30.0, InvoiceBalance::lateFee($r, '2026-11-10', '2026-12-30'));
    }

    public function test_rule_none_means_no_fee(): void
    {
        $this->assertSame(0.0, InvoiceBalance::lateFee(new FeeRule('none', 100), '2026-01-01', '2026-12-01'));
    }

    public function test_unpaid_partial_paid_statuses(): void
    {
        $rule = new FeeRule('flat', 50);
        $a = InvoiceBalance::summarize(500, '2026-11-20', 0, 0, 0, '2026-11-10', $rule);
        $this->assertSame('unpaid', $a['status']);
        $this->assertSame(500.0, $a['due']);
        $this->assertFalse($a['overdue']);

        $b = InvoiceBalance::summarize(500, '2026-11-20', 0, 200, 0, '2026-11-10', $rule);
        $this->assertSame('partial', $b['status']);
        $this->assertSame(300.0, $b['due']);

        $c = InvoiceBalance::summarize(500, '2026-11-20', 0, 500, 0, '2026-11-10', $rule);
        $this->assertSame('paid', $c['status']);
        $this->assertSame(0.0, $c['due']);
    }

    public function test_overdue_adds_late_fee(): void
    {
        $s = InvoiceBalance::summarize(500, '2026-11-01', 0, 0, 0, '2026-11-10', new FeeRule('flat', 50));
        $this->assertSame(50.0, $s['late_fee']);
        $this->assertSame(550.0, $s['due']);
        $this->assertTrue($s['overdue']);
    }

    public function test_late_fee_freezes_after_full_payment(): void
    {
        $rule = new FeeRule('per_day', 10);
        // ১০ দিন দেরিতে পুরো পরিশোধ: দেরির ফি ১০০ জমা হয়েছে
        $paid = InvoiceBalance::summarize(500, '2026-11-01', 100, 600, 0, '2026-12-31', $rule);
        $this->assertSame(100.0, $paid['late_fee']);
        $this->assertSame(0.0, $paid['due']);
        $this->assertSame('paid', $paid['status']);
    }

    public function test_on_time_payment_stays_free_of_late_fee_forever(): void
    {
        $s = InvoiceBalance::summarize(500, '2026-11-10', 0, 500, 0, '2027-06-01', new FeeRule('flat', 50));
        $this->assertSame(0.0, $s['late_fee']);
        $this->assertSame('paid', $s['status']);
    }

    public function test_partial_payment_late_fee_keeps_growing_until_settled(): void
    {
        $rule = new FeeRule('per_day', 10);
        $s1 = InvoiceBalance::summarize(500, '2026-11-01', 0, 200, 0, '2026-11-06', $rule);
        $s2 = InvoiceBalance::summarize(500, '2026-11-01', 0, 200, 0, '2026-11-11', $rule);
        $this->assertSame(50.0, $s1['late_fee']);
        $this->assertSame(100.0, $s2['late_fee']);
        $this->assertSame(400.0, $s2['due']);
    }

    public function test_waiver_reduces_due_and_can_settle(): void
    {
        $s = InvoiceBalance::summarize(500, '2026-11-01', 50, 450, 100, '2026-12-01', new FeeRule('flat', 50));
        $this->assertSame(0.0, $s['due']);
        $this->assertSame('paid', $s['status']);
    }
}
