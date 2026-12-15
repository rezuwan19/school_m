<?php

namespace App\Http\Controllers\Biometric;

use App\Http\Controllers\Controller;
use App\Models\BiometricDevice;
use App\Models\BiometricDeviceLog;
use App\Models\BiometricRawLog;
use App\Models\BiometricUserMapping;
use App\Models\Teacher;
use App\Services\Biometric\BiometricAttendanceProcessor;
use App\Services\Biometric\ZktecoPayloadParser;
use App\Services\Telegram\TelegramAlertService;
use App\Support\SchoolTime;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

class ZktecoAdmsController extends Controller
{
    public function __construct(
        private readonly ZktecoPayloadParser $parser,
        private readonly BiometricAttendanceProcessor $processor,
    ) {}

    /**
     * GET /iclock/cdata — Device handshake and configuration sync.
     */
    public function handshake(Request $request): Response
    {
        [$device, $errorResponse] = $this->authenticateDevice($request, '/iclock/cdata');
        if ($errorResponse !== null) {
            return $errorResponse;
        }

        $now = now();
        $updates = [
            'last_seen_at' => $now,
            'ip_address' => $request->ip(),
        ];

        $firmware = trim((string) ($request->query('pushver') ?? $request->query('FWVersion') ?? ''));
        if ($firmware !== '') {
            $updates['firmware_version'] = mb_substr($firmware, 0, 80);
        }

        $device->forceFill($updates)->save();

        $optionsRequested = strtolower(trim((string) $request->query('options', ''))) === 'all';
        $body = $optionsRequested
            ? implode("\n", [
                'GET OPTION FROM: ' . $device->serial_number,
                'ATTLOGStamp=0',
                'OPERLOGStamp=0',
                'ErrorDelay=60',
                'Delay=30',
                'TransTimes=00:00;14:05',
                'TransInterval=1',
                'TransFlag=1111000000',
                'Realtime=1',
                'Encrypt=0',
            ]) . "\n"
            : "OK\n";

        $this->logDeviceRequest(
            device: $device,
            serialNumber: $device->serial_number,
            request: $request,
            endpoint: '/iclock/cdata',
            httpStatus: 200,
            summary: $optionsRequested ? 'Handshake options sent' : 'Handshake acknowledged',
        );

        return $this->plainText($body, 200);
    }

    /**
     * POST /iclock/cdata — Receive attendance logs (table=ATTLOG) or operational payloads.
     */
    public function receive(Request $request): Response
    {
        [$device, $errorResponse] = $this->authenticateDevice($request, '/iclock/cdata');
        if ($errorResponse !== null) {
            return $errorResponse;
        }

        $now = now();
        $table = strtoupper(trim((string) $request->query('table', '')));
        $rawBody = (string) $request->getContent();

        if ($table !== 'ATTLOG') {
            $device->forceFill([
                'last_seen_at' => $now,
                'ip_address' => $request->ip(),
            ])->save();

            $this->logDeviceRequest(
                device: $device,
                serialNumber: $device->serial_number,
                request: $request,
                endpoint: '/iclock/cdata',
                httpStatus: 200,
                summary: 'Acknowledged non-ATTLOG table: ' . ($table !== '' ? $table : 'UNSPECIFIED'),
            );

            return $this->plainText("OK\n", 200);
        }

        $parsed = $this->parser->parseAttLog($rawBody);
        $accepted = 0;
        $duplicates = 0;
        $unmapped = 0;
        $malformed = count($parsed['errors']);
        $affectedTeacherDates = [];

        foreach ($parsed['entries'] as $entry) {
            $payloadHash = BiometricRawLog::computePayloadHash($device->serial_number, $entry['raw_line']);

            if (BiometricRawLog::query()->where('payload_hash', $payloadHash)->exists()) {
                $duplicates++;
                continue;
            }

            $mapping = BiometricUserMapping::resolveForDevice($device->id, $entry['device_user_id']);
            $status = $mapping ? 'pending' : 'unmapped_user';
            if (! $mapping) {
                $unmapped++;
            }

            try {
                BiometricRawLog::query()->create([
                    'biometric_device_id' => $device->id,
                    'serial_number' => $device->serial_number,
                    'device_user_id' => $entry['device_user_id'],
                    'teacher_id' => $mapping?->teacher_id,
                    'biometric_user_mapping_id' => $mapping?->id,
                    'punched_at' => $entry['punched_at'],
                    'received_at' => $now,
                    'punch_state' => $entry['punch_state'],
                    'verify_mode' => $entry['verify_mode'],
                    'work_code' => $entry['work_code'],
                    'raw_line' => $entry['raw_line'],
                    'payload_hash' => $payloadHash,
                    'processing_status' => $status,
                    'error_message' => null,
                    'created_at' => $now,
                ]);
                $accepted++;

                if ($mapping && $mapping->teacher_id) {
                    $dateKey = $entry['punched_at']->format('Y-m-d');
                    $affectedTeacherDates[$mapping->teacher_id . '|' . $dateKey] = [
                        'teacher_id' => (int) $mapping->teacher_id,
                        'date' => $dateKey,
                    ];
                }
            } catch (QueryException $e) {
                if ($this->isUniqueConstraintViolation($e)) {
                    $duplicates++;
                    continue;
                }

                throw $e;
            }
        }

        // Real-time attendance processing hook for mapped punches (never blocks device ACK)
        if ($affectedTeacherDates !== []) {
            $teacherIds = array_values(array_unique(array_column($affectedTeacherDates, 'teacher_id')));
            $teachers = Teacher::query()->with(['attendanceShift', 'user'])->whereIn('id', $teacherIds)->get()->keyBy('id');
            $telegram = app(TelegramAlertService::class);

            foreach ($affectedTeacherDates as $pair) {
                $teacher = $teachers->get($pair['teacher_id']);
                if (! $teacher) {
                    continue;
                }

                try {
                    $att = $this->processor->processTeacherDate($teacher, $pair['date']);
                    if ($att && ! empty($teacher->telegram_chat_id)) {
                        $action = $att->check_out_at ? 'check_out' : 'check_in';
                        $stamp = $att->check_out_at ?? $att->check_in_at;
                        if ($stamp) {
                            $telegram->notifyPersonalTeacherAttendance(
                                $teacher,
                                $action,
                                (string) $att->status,
                                SchoolTime::fmt($stamp),
                                $pair['date']
                            );
                        }
                    }
                } catch (\Throwable $e) {
                    Log::warning('Biometric real-time processing failed', [
                        'teacher_id' => $teacher->id,
                        'date' => $pair['date'],
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        }

        $device->forceFill([
            'last_seen_at' => $now,
            'last_sync_at' => $now,
            'ip_address' => $request->ip(),
        ])->save();

        $summary = sprintf(
            'ATTLOG batch: accepted=%d, duplicates=%d, unmapped=%d, malformed=%d',
            $accepted,
            $duplicates,
            $unmapped,
            $malformed
        );

        $firstError = $parsed['errors'][0]['reason'] ?? null;

        $this->logDeviceRequest(
            device: $device,
            serialNumber: $device->serial_number,
            request: $request,
            endpoint: '/iclock/cdata',
            httpStatus: 200,
            summary: $summary,
            payloadExcerpt: $this->safeExcerpt($rawBody),
            errorMessage: $firstError,
        );

        return $this->plainText("OK: {$accepted}\n", 200);
    }

    /**
     * GET /iclock/getrequest — Device heartbeat and pending command poll.
     */
    public function getRequest(Request $request): Response
    {
        [$device, $errorResponse] = $this->authenticateDevice($request, '/iclock/getrequest');
        if ($errorResponse !== null) {
            return $errorResponse;
        }

        $device->forceFill([
            'last_seen_at' => now(),
            'ip_address' => $request->ip(),
        ])->save();

        $this->logDeviceRequest(
            device: $device,
            serialNumber: $device->serial_number,
            request: $request,
            endpoint: '/iclock/getrequest',
            httpStatus: 200,
            summary: 'Heartbeat acknowledged',
        );

        return $this->plainText("OK\n", 200);
    }

    /**
     * POST /iclock/devicecmd — Device command execution acknowledgement.
     */
    public function deviceCmd(Request $request): Response
    {
        [$device, $errorResponse] = $this->authenticateDevice($request, '/iclock/devicecmd');
        if ($errorResponse !== null) {
            return $errorResponse;
        }

        $device->forceFill([
            'last_seen_at' => now(),
            'ip_address' => $request->ip(),
        ])->save();

        $this->logDeviceRequest(
            device: $device,
            serialNumber: $device->serial_number,
            request: $request,
            endpoint: '/iclock/devicecmd',
            httpStatus: 200,
            summary: 'Device command ack received',
            payloadExcerpt: $this->safeExcerpt((string) $request->getContent()),
        );

        return $this->plainText("OK\n", 200);
    }

    /**
     * Validate device serial number, enabled state, and optional per-device push token.
     *
     * @return array{0: ?BiometricDevice, 1: ?Response}
     */
    private function authenticateDevice(Request $request, string $endpoint): array
    {
        $serial = strtoupper(trim((string) ($request->query('SN') ?? $request->query('sn') ?? '')));

        if ($serial === '') {
            $this->logDeviceRequest(
                device: null,
                serialNumber: 'MISSING',
                request: $request,
                endpoint: $endpoint,
                httpStatus: 400,
                summary: 'Rejected request: missing SN',
                errorMessage: 'Missing device serial number (SN).',
            );

            return [null, $this->plainText("ERROR: MISSING_SN\n", 400)];
        }

        $device = BiometricDevice::query()
            ->whereRaw('UPPER(serial_number) = ?', [$serial])
            ->first();

        if (! $device) {
            $this->logDeviceRequest(
                device: null,
                serialNumber: mb_substr($serial, 0, 64),
                request: $request,
                endpoint: $endpoint,
                httpStatus: 403,
                summary: 'Rejected request: unregistered serial number',
                errorMessage: 'Device serial number is not registered.',
            );

            return [null, $this->plainText("ERROR: UNKNOWN_DEVICE\n", 403)];
        }

        if (! $device->is_enabled) {
            $this->logDeviceRequest(
                device: $device,
                serialNumber: $device->serial_number,
                request: $request,
                endpoint: $endpoint,
                httpStatus: 403,
                summary: 'Rejected request: device disabled',
                errorMessage: 'Device is disabled.',
            );

            return [null, $this->plainText("ERROR: DEVICE_DISABLED\n", 403)];
        }

        $providedToken = $request->header('X-Biometric-Token')
            ?? $request->query('token');

        if (! $device->matchesToken(is_string($providedToken) ? $providedToken : null)) {
            $this->logDeviceRequest(
                device: $device,
                serialNumber: $device->serial_number,
                request: $request,
                endpoint: $endpoint,
                httpStatus: 401,
                summary: 'Rejected request: invalid push token',
                errorMessage: 'Push token verification failed.',
            );

            return [null, $this->plainText("ERROR: UNAUTHORIZED\n", 401)];
        }

        return [$device, null];
    }

    private function logDeviceRequest(
        ?BiometricDevice $device,
        string $serialNumber,
        Request $request,
        string $endpoint,
        int $httpStatus,
        ?string $summary = null,
        ?string $payloadExcerpt = null,
        ?string $errorMessage = null,
    ): void {
        BiometricDeviceLog::query()->create([
            'biometric_device_id' => $device?->id,
            'serial_number' => mb_substr($serialNumber, 0, 64),
            'endpoint' => mb_substr($endpoint, 0, 80),
            'method' => mb_substr(strtoupper($request->method()), 0, 10),
            'ip_address' => $request->ip(),
            'http_status' => $httpStatus,
            'summary' => $summary !== null ? mb_substr($summary, 0, 255) : null,
            'payload_excerpt' => $payloadExcerpt,
            'error_message' => $errorMessage !== null ? mb_substr($errorMessage, 0, 255) : null,
            'created_at' => now(),
        ]);
    }

    private function safeExcerpt(string $body): ?string
    {
        $trimmed = trim($body);
        if ($trimmed === '') {
            return null;
        }

        return mb_substr($trimmed, 0, 1000);
    }

    private function isUniqueConstraintViolation(QueryException $e): bool
    {
        $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
        $driverCode = (int) ($e->errorInfo[1] ?? 0);

        return in_array($sqlState, ['23000', '23505'], true)
            || in_array($driverCode, [1062, 19, 2067], true);
    }

    private function plainText(string $body, int $status): Response
    {
        return response($body, $status, [
            'Content-Type' => 'text/plain; charset=UTF-8',
        ]);
    }
}
