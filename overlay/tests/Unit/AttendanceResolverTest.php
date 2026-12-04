<?php

namespace Tests\Unit;

use App\Services\Attendance\AttendanceResolver;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

class AttendanceResolverTest extends TestCase
{
    private function r(): AttendanceResolver
    {
        return new AttendanceResolver('08:00', 10, 60, '12:00');
    }

    private function at(string $t): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-11-30 ' . $t);
    }

    public function test_first_scan_present_until_grace_then_late(): void
    {
        $this->assertSame(['action' => 'check_in', 'status' => 'present'], $this->r()->decide(null, $this->at('07:45:00')));
        $this->assertSame(['action' => 'check_in', 'status' => 'present'], $this->r()->decide(null, $this->at('08:10:00')));
        $this->assertSame(['action' => 'check_in', 'status' => 'late'], $this->r()->decide(null, $this->at('08:10:01')));
        $this->assertSame(['action' => 'check_in', 'status' => 'late'], $this->r()->decide(null, $this->at('10:30:00')));
    }

    public function test_rescan_within_gap_is_duplicate(): void
    {
        $ex = ['check_in_at' => '2026-11-30 08:03:00', 'check_out_at' => null];
        $this->assertSame('duplicate', $this->r()->decide($ex, $this->at('08:03:40'))['action']);
    }

    public function test_rescan_before_checkout_time_is_already_present(): void
    {
        $ex = ['check_in_at' => '2026-11-30 08:03:00', 'check_out_at' => null];
        $this->assertSame('already_present', $this->r()->decide($ex, $this->at('09:30:00'))['action']);
    }

    public function test_scan_after_checkout_time_checks_out_and_updates_last_exit(): void
    {
        $ex = ['check_in_at' => '2026-11-30 08:03:00', 'check_out_at' => null];
        $this->assertSame('check_out', $this->r()->decide($ex, $this->at('12:30:00'))['action']);
        $ex2 = ['check_in_at' => '2026-11-30 08:03:00', 'check_out_at' => '2026-11-30 12:30:00'];
        $this->assertSame('duplicate', $this->r()->decide($ex2, $this->at('12:30:30'))['action']);
        $this->assertSame('check_out', $this->r()->decide($ex2, $this->at('13:10:00'))['action']);
    }
}
