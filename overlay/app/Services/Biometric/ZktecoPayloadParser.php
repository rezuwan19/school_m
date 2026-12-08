<?php

namespace App\Services\Biometric;

use App\Support\SchoolTime;
use Carbon\CarbonImmutable;

class ZktecoPayloadParser
{
    public const STATE_CHECK_IN = 'check_in';
    public const STATE_CHECK_OUT = 'check_out';
    public const STATE_BREAK_OUT = 'break_out';
    public const STATE_BREAK_IN = 'break_in';
    public const STATE_OVERTIME_IN = 'overtime_in';
    public const STATE_OVERTIME_OUT = 'overtime_out';
    public const STATE_UNSPECIFIED = 'unspecified';

    /**
     * Classify a documented ZKTeco TA Push punch state value.
     *
     * Documented TA Push ATTLOG states:
     * 0 = Check-In, 1 = Check-Out, 2 = Break-Out, 3 = Break-In, 4 = Overtime-In, 5 = Overtime-Out.
     */
    public static function classifyPunchState(?string $rawState): string
    {
        return match (trim((string) $rawState)) {
            '0' => self::STATE_CHECK_IN,
            '1' => self::STATE_CHECK_OUT,
            '2' => self::STATE_BREAK_OUT,
            '3' => self::STATE_BREAK_IN,
            '4' => self::STATE_OVERTIME_IN,
            '5' => self::STATE_OVERTIME_OUT,
            default => self::STATE_UNSPECIFIED,
        };
    }

    /**
     * Parse ZKTeco TA Push ATTLOG plain-text payload into structured per-line records.
     * Malformed lines are isolated in `errors` and never abort valid lines in the same batch.
     *
     * Standard TA Push ATTLOG line format (tab-separated):
     * PIN \t YYYY-MM-DD HH:MM:SS \t PunchState \t VerifyMode \t WorkCode [\t Reserved...]
     *
     * @return array{
     *     entries: array<int, array{
     *         line_number: int,
     *         device_user_id: string,
     *         punched_at: CarbonImmutable,
     *         punch_state: ?string,
     *         punch_category: string,
     *         verify_mode: ?string,
     *         work_code: ?string,
     *         raw_line: string
     *     }>,
     *     errors: array<int, array{line_number: int, reason: string, raw_line: string}>
     * }
     */
    public function parseAttLog(string $payload, ?string $timezone = null): array
    {
        $tz = $timezone ?: SchoolTime::timezone();
        $entries = [];
        $errors = [];

        $lines = preg_split('/\r\n|\r|\n/', $payload) ?: [];

        foreach ($lines as $idx => $line) {
            $lineNumber = $idx + 1;
            $trimmed = trim($line);
            if ($trimmed === '') {
                continue;
            }

            $parts = explode("\t", $trimmed);
            if (count($parts) < 2) {
                $errors[] = [
                    'line_number' => $lineNumber,
                    'reason' => 'Expected at least 2 tab-separated columns (PIN and timestamp).',
                    'raw_line' => mb_substr($trimmed, 0, 500),
                ];
                continue;
            }

            $deviceUserId = trim($parts[0]);
            $timestampRaw = trim($parts[1]);

            if ($deviceUserId === '' || strlen($deviceUserId) > 64) {
                $errors[] = [
                    'line_number' => $lineNumber,
                    'reason' => 'Invalid or empty device user ID.',
                    'raw_line' => mb_substr($trimmed, 0, 500),
                ];
                continue;
            }

            $punchedAt = $this->parseTimestamp($timestampRaw, $tz);
            if (! $punchedAt) {
                $errors[] = [
                    'line_number' => $lineNumber,
                    'reason' => 'Invalid punch timestamp format.',
                    'raw_line' => mb_substr($trimmed, 0, 500),
                ];
                continue;
            }

            $punchState = isset($parts[2]) && trim($parts[2]) !== '' ? mb_substr(trim($parts[2]), 0, 16) : null;
            $verifyMode = isset($parts[3]) && trim($parts[3]) !== '' ? mb_substr(trim($parts[3]), 0, 16) : null;
            $workCode = isset($parts[4]) && trim($parts[4]) !== '' ? mb_substr(trim($parts[4]), 0, 32) : null;

            $entries[] = [
                'line_number' => $lineNumber,
                'device_user_id' => $deviceUserId,
                'punched_at' => $punchedAt,
                'punch_state' => $punchState,
                'punch_category' => self::classifyPunchState($punchState),
                'verify_mode' => $verifyMode,
                'work_code' => $workCode,
                'raw_line' => mb_substr($trimmed, 0, 500),
            ];
        }

        return [
            'entries' => $entries,
            'errors' => $errors,
        ];
    }

    private function parseTimestamp(string $raw, string $timezone): ?CarbonImmutable
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $raw)) {
            return null;
        }

        try {
            $parsed = CarbonImmutable::createFromFormat('Y-m-d H:i:s', $raw, $timezone);
            if (! $parsed || $parsed->format('Y-m-d H:i:s') !== $raw) {
                return null;
            }

            return $parsed;
        } catch (\Throwable) {
            return null;
        }
    }
}
