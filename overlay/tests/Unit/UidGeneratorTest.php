<?php

namespace Tests\Unit;

use App\Services\Identity\UidGenerator;
use PHPUnit\Framework\TestCase;

class UidGeneratorTest extends TestCase
{
    public function test_format_and_parse_roundtrip(): void
    {
        $uid = UidGenerator::format('S', 123);
        $this->assertMatchesRegularExpression('/^S000123\d$/', $uid);
        $p = UidGenerator::parse($uid);
        $this->assertSame('student', $p['type']);
        $this->assertSame(123, $p['number']);
        $this->assertSame('teacher', UidGenerator::parse(UidGenerator::format('T', 7))['type']);
    }

    public function test_known_check_digit(): void
    {
        // Luhn: 000123 -> 0 (পরিচিত গণনা হাতে মিলিয়ে নেওয়া)
        $this->assertSame(0, UidGenerator::checkDigit('000123'));
        $this->assertSame('S0001230', UidGenerator::format('S', 123));
    }

    public function test_scanner_noise_is_normalized(): void
    {
        $uid = UidGenerator::format('S', 45);
        $this->assertTrue(UidGenerator::isValid('  ' . strtolower($uid) . " \n"));
        $this->assertTrue(UidGenerator::isValid(substr($uid, 0, 4) . '-' . substr($uid, 4)));
    }

    public function test_invalid_inputs_rejected(): void
    {
        $this->assertNull(UidGenerator::parse(''));
        $this->assertNull(UidGenerator::parse('S123'));
        $this->assertNull(UidGenerator::parse('X0001237'));      // অজানা প্রিফিক্স
        $this->assertNull(UidGenerator::parse('S000123Z'));
        $good = UidGenerator::format('S', 123);
        $bad = substr($good, 0, -1) . (((int) substr($good, -1) + 1) % 10);
        $this->assertNull(UidGenerator::parse($bad));            // ভুল চেক ডিজিট
    }

    public function test_every_single_digit_typo_is_detected(): void
    {
        for ($n = 1; $n <= 1500; $n++) {
            $uid = UidGenerator::format('S', $n);
            for ($pos = 1; $pos < strlen($uid); $pos++) {
                for ($d = 0; $d <= 9; $d++) {
                    if ((string) $d === $uid[$pos]) {
                        continue;
                    }
                    $typo = substr($uid, 0, $pos) . $d . substr($uid, $pos + 1);
                    $this->assertNull(UidGenerator::parse($typo), "typo not detected: $uid -> $typo");
                }
            }
        }
    }

    public function test_adjacent_swaps_detected_except_09(): void
    {
        for ($n = 1; $n <= 1500; $n++) {
            $uid = UidGenerator::format('S', $n);
            for ($pos = 1; $pos < strlen($uid) - 1; $pos++) {
                $a = $uid[$pos];
                $b = $uid[$pos + 1];
                if ($a === $b || (($a === '0' && $b === '9') || ($a === '9' && $b === '0'))) {
                    continue;
                }
                $swap = substr($uid, 0, $pos) . $b . $a . substr($uid, $pos + 2);
                $this->assertNull(UidGenerator::parse($swap), "swap not detected: $uid -> $swap");
            }
        }
    }
}
