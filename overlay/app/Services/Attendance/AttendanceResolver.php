<?php

declare(strict_types=1);

namespace App\Services\Attendance;

use DateTimeImmutable;

/**
 * একটি স্ক্যানে কী হবে: চেক-ইন (উপস্থিত/দেরি), চেক-আউট, নাকি ডুপ্লিকেট (উপেক্ষা)।
 */
final class AttendanceResolver
{
    public function __construct(
        private string $startTime = '08:00',
        private int $lateAfterMinutes = 10,
        private int $minGapSeconds = 60,
        private string $checkoutAfter = '12:00',
        private int $checkoutMinMinutes = 20,
    ) {
    }

    /**
     * @param  array{check_in_at: string, check_out_at: ?string}|null  $existing  আজকের রেকর্ড
     * @return array{action: string, status: ?string}
     *   action: check_in | check_out | duplicate | already_present
     */
    public function decide(?array $existing, DateTimeImmutable $now): array
    {
        if ($existing === null) {
            $lateAt = (new DateTimeImmutable($now->format('Y-m-d') . ' ' . $this->startTime . ':00', $now->getTimezone()))
                ->modify('+' . $this->lateAfterMinutes . ' minutes');

            return ['action' => 'check_in', 'status' => $now > $lateAt ? 'late' : 'present'];
        }

        $last = new DateTimeImmutable($existing['check_out_at'] ?? $existing['check_in_at'], $now->getTimezone());
        if ($now->getTimestamp() - $last->getTimestamp() < $this->minGapSeconds) {
            return ['action' => 'duplicate', 'status' => null];
        }

        // Cooldown after Check-In (default 20 min): prevents accidental early re-scan while allowing
        // emergency early check-out any time after cooldown; subsequent scans update Check-Out (Last-Out).
        if ($this->checkoutMinMinutes > 0) {
            $checkIn = new DateTimeImmutable($existing['check_in_at'], $now->getTimezone());
            if (($now->getTimestamp() - $checkIn->getTimestamp()) < ($this->checkoutMinMinutes * 60)) {
                return ['action' => 'already_present', 'status' => null];
            }

            return ['action' => 'check_out', 'status' => null];
        }

        $time = $now->format('H:i');
        if ($this->checkoutAfter !== '' && $time < $this->checkoutAfter) {
            return ['action' => 'already_present', 'status' => null];
        }

        return ['action' => 'check_out', 'status' => null];
    }
}
