<?php

namespace Tests\Unit;

use App\Services\Scan\ScanAccess;
use PHPUnit\Framework\TestCase;

class ScanAccessTest extends TestCase
{
    public function test_accountant_sees_money_not_results(): void
    {
        $s = ScanAccess::sections(['accountant']);
        foreach (['identity', 'class', 'dues_detail', 'payments', 'collect_fee'] as $k) {
            $this->assertContains($k, $s);
        }
        foreach (['contact', 'results', 'attendance', 'history', 'admission'] as $k) {
            $this->assertNotContains($k, $s);
        }
    }

    public function test_class_head_sees_student_info_but_no_money_detail_or_collection(): void
    {
        $s = ScanAccess::sections(['teacher'], true, false);
        foreach (['identity', 'contact', 'class', 'admission', 'attendance', 'results', 'history', 'dues_status'] as $k) {
            $this->assertContains($k, $s);
        }
        foreach (['dues_detail', 'payments', 'collect_fee'] as $k) {
            $this->assertNotContains($k, $s);
        }
    }

    public function test_subject_teacher_and_unrelated_teacher_are_limited(): void
    {
        $this->assertSame(['identity', 'contact', 'class', 'admission', 'attendance'], ScanAccess::sections(['teacher'], false, true));
        $this->assertSame(['identity', 'class', 'attendance'], ScanAccess::sections(['teacher'], false, false));
        $this->assertSame(['identity', 'class'], ScanAccess::sections(['attendance_scanner']));
    }

    public function test_principal_sees_everything_except_collecting_cash(): void
    {
        $s = ScanAccess::sections(['principal']);
        $this->assertCount(count(ScanAccess::ALL) - 1, $s);
        $this->assertNotContains('collect_fee', $s);
        $this->assertContains('dues_detail', $s);
        $this->assertContains('results', $s);
        $this->assertContains('admission', $s);
    }

    public function test_super_admin_all_and_unknown_roles_nothing(): void
    {
        $this->assertSame(ScanAccess::ALL, ScanAccess::sections(['super_admin']));
        $this->assertSame([], ScanAccess::sections(['student']));
        $this->assertSame([], ScanAccess::sections(['guardian']));
        $this->assertSame([], ScanAccess::sections([]));
    }

    public function test_multiple_roles_combine(): void
    {
        $s = ScanAccess::sections(['accountant', 'teacher'], true, false);
        $this->assertContains('collect_fee', $s);
        $this->assertContains('results', $s);
    }
}
