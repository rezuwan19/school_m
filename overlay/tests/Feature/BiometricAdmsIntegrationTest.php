<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AttendanceShift;
use App\Models\BiometricDevice;
use App\Models\BiometricDeviceLog;
use App\Models\BiometricRawLog;
use App\Models\BiometricUserMapping;
use App\Models\Setting;
use App\Models\Teacher;
use App\Models\TeacherLeave;
use App\Models\User;
use App\Services\Biometric\ZktecoPayloadParser;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class BiometricAdmsIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private function createTeacher(string $name, string $employeeNo): Teacher
    {
        $user = User::factory()->create([
            'name' => $name,
        ]);

        return Teacher::query()->create([
            'user_id' => $user->id,
            'employee_no' => $employeeNo,
            'designation' => 'Assistant Teacher',
            'is_active' => true,
        ]);
    }

    private function createDevice(array $overrides = []): BiometricDevice
    {
        return BiometricDevice::query()->create(array_merge([
            'name' => 'Main Gate SenseFace 2A',
            'serial_number' => 'SF2A00112233',
            'model' => 'ZKTeco SenseFace 2A',
            'location' => 'Main Gate',
            'protocol_mode' => 'ta_push',
            'is_enabled' => true,
        ], $overrides));
    }

    public function test_phase_3a_migrations_schema_and_rollback_safety(): void
    {
        $this->assertTrue(Schema::hasTable('attendance_shifts'));
        $this->assertTrue(Schema::hasTable('biometric_devices'));
        $this->assertTrue(Schema::hasTable('biometric_device_logs'));
        $this->assertTrue(Schema::hasTable('biometric_user_mappings'));
        $this->assertTrue(Schema::hasTable('biometric_raw_logs'));
        $this->assertTrue(Schema::hasTable('teacher_leaves'));
        $this->assertTrue(Schema::hasColumn('teachers', 'attendance_shift_id'));
        $this->assertTrue(Schema::hasColumns('attendances', [
            'shift_id',
            'first_punch_at',
            'last_punch_at',
            'punch_count',
            'break_minutes',
            'worked_minutes',
            'overtime_minutes',
            'is_late',
            'late_minutes',
            'is_early_leave',
            'early_leave_minutes',
            'is_half_day',
            'is_incomplete_punch',
            'is_manual_override',
            'override_note',
        ]));

        // Verify attendances.check_in_at is now nullable and status/source accept wider biometric values
        $teacher = $this->createTeacher('Karim Uddin', 'EMP-101');
        $shift = AttendanceShift::query()->create([
            'name' => 'Morning Shift',
            'start_time' => '08:00',
            'end_time' => '14:00',
            'is_default' => true,
        ]);
        $teacher->update(['attendance_shift_id' => $shift->id]);

        $attendance = Attendance::query()->create([
            'person_type' => 'teacher',
            'person_id' => $teacher->id,
            'attendance_date' => '2026-12-08',
            'check_in_at' => null,
            'status' => 'absent',
            'source' => 'biometric',
            'shift_id' => $shift->id,
        ]);

        $this->assertNull($attendance->fresh()->check_in_at);
        $this->assertSame('absent', $attendance->fresh()->status);
        $this->assertSame('biometric', $attendance->fresh()->source);

        // Verify teacher_leaves works
        TeacherLeave::query()->create([
            'teacher_id' => $teacher->id,
            'leave_date' => '2026-12-09',
            'leave_type' => 'sick',
            'reason' => 'Medical leave',
        ]);
        $this->assertDatabaseHas('teacher_leaves', [
            'teacher_id' => $teacher->id,
            'leave_type' => 'sick',
        ]);

        // Verify rollback of the biometric migrations succeeds cleanly and re-migrate restores them
        $exitRollback = Artisan::call('migrate:rollback', ['--step' => 4]);
        $this->assertSame(0, $exitRollback);
        $this->assertFalse(Schema::hasTable('biometric_raw_logs'));
        $this->assertFalse(Schema::hasTable('attendance_shifts'));
        $this->assertFalse(Schema::hasTable('teacher_leaves'));

        $exitMigrate = Artisan::call('migrate');
        $this->assertSame(0, $exitMigrate);
        $this->assertTrue(Schema::hasTable('biometric_raw_logs'));
        $this->assertTrue(Schema::hasTable('attendance_shifts'));
        $this->assertTrue(Schema::hasTable('teacher_leaves'));
    }

    public function test_device_serial_validation_disabled_state_and_push_token_auth(): void
    {
        // Missing SN -> 400
        $this->get('/iclock/cdata')
            ->assertStatus(400)
            ->assertSee('ERROR: MISSING_SN');

        // Unregistered SN -> 403
        $this->get('/iclock/cdata?SN=UNKNOWN999')
            ->assertStatus(403)
            ->assertSee('ERROR: UNKNOWN_DEVICE');

        // Disabled device -> 403
        $disabled = $this->createDevice([
            'serial_number' => 'DISABLED01',
            'is_enabled' => false,
        ]);
        $this->get('/iclock/cdata?SN=' . $disabled->serial_number)
            ->assertStatus(403)
            ->assertSee('ERROR: DEVICE_DISABLED');

        // Token-protected device -> 401 without token or with wrong token, 200 with valid header or query token
        $secured = $this->createDevice([
            'serial_number' => 'SECURED01',
            'push_token' => 'secret-token-xyz',
        ]);

        $this->get('/iclock/getrequest?SN=SECURED01')
            ->assertStatus(401)
            ->assertSee('ERROR: UNAUTHORIZED');

        $this->get('/iclock/getrequest?SN=SECURED01&token=wrong')
            ->assertStatus(401)
            ->assertSee('ERROR: UNAUTHORIZED');

        $this->withHeader('X-Biometric-Token', 'secret-token-xyz')
            ->get('/iclock/getrequest?SN=SECURED01')
            ->assertOk()
            ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
            ->assertSee('OK');

        // Ensure push_token secret is never logged in biometric_device_logs
        $leaked = BiometricDeviceLog::query()
            ->where('summary', 'like', '%secret-token-xyz%')
            ->orWhere('payload_excerpt', 'like', '%secret-token-xyz%')
            ->orWhere('error_message', 'like', '%secret-token-xyz%')
            ->exists();
        $this->assertFalse($leaked);
    }

    public function test_adms_handshake_heartbeat_devicecmd_and_online_status_derivation(): void
    {
        Setting::put('attendance.device_offline_minutes', '10');
        $device = $this->createDevice(['serial_number' => 'SF2A_HANDSHAKE']);

        $this->assertSame('unknown', $device->connectionStatus());

        // Handshake with options=all
        $resp = $this->get('/iclock/cdata?SN=SF2A_HANDSHAKE&options=all&pushver=2.4.1');
        $resp->assertOk()
            ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
            ->assertSee('GET OPTION FROM: SF2A_HANDSHAKE')
            ->assertSee('ATTLOGStamp=0')
            ->assertSee('Realtime=1');

        $device->refresh();
        $this->assertNotNull($device->last_seen_at);
        $this->assertSame('2.4.1', $device->firmware_version);
        $this->assertSame('online', $device->connectionStatus());

        // Heartbeat
        $this->get('/iclock/getrequest?SN=SF2A_HANDSHAKE')
            ->assertOk()
            ->assertSee('OK');

        // Command ack
        $this->call('POST', '/iclock/devicecmd?SN=SF2A_HANDSHAKE', [], [], [], ['CONTENT_TYPE' => 'text/plain'], "ID=101&Return=0&CMD=INFO\n")
            ->assertOk()
            ->assertSee('OK');

        // Simulate stale heartbeat -> offline
        $device->forceFill(['last_seen_at' => now()->subMinutes(15)])->save();
        $this->assertSame('offline', $device->fresh()->connectionStatus());
    }

    public function test_payload_parser_classifies_all_zkteco_states_and_isolates_malformed_lines(): void
    {
        $parser = new ZktecoPayloadParser();
        $payload = implode("\n", [
            "101\t2026-12-08 08:02:15\t0\t15\t0",
            "101\t2026-12-08 11:00:00\t2\t15\t0",
            "101\t2026-12-08 11:20:00\t3\t15\t0",
            "101\t2026-12-08 14:05:00\t1\t15\t0",
            "101\t2026-12-08 15:00:00\t4\t15\t0",
            "101\t2026-12-08 17:00:00\t5\t15\t0",
            "MALFORMED_SINGLE_COLUMN",
            "102\tNOT_A_DATE\t0\t1",
            "103\t2026-12-08 08:15:00",
        ]);

        $result = $parser->parseAttLog($payload, 'Asia/Dhaka');

        $this->assertCount(7, $result['entries']);
        $this->assertCount(2, $result['errors']);

        $this->assertSame(ZktecoPayloadParser::STATE_CHECK_IN, $result['entries'][0]['punch_category']);
        $this->assertSame(ZktecoPayloadParser::STATE_BREAK_OUT, $result['entries'][1]['punch_category']);
        $this->assertSame(ZktecoPayloadParser::STATE_BREAK_IN, $result['entries'][2]['punch_category']);
        $this->assertSame(ZktecoPayloadParser::STATE_CHECK_OUT, $result['entries'][3]['punch_category']);
        $this->assertSame(ZktecoPayloadParser::STATE_OVERTIME_IN, $result['entries'][4]['punch_category']);
        $this->assertSame(ZktecoPayloadParser::STATE_OVERTIME_OUT, $result['entries'][5]['punch_category']);
        $this->assertSame(ZktecoPayloadParser::STATE_UNSPECIFIED, $result['entries'][6]['punch_category']);
    }

    public function test_attlog_ingestion_per_line_duplicate_handling_unknown_users_and_operlog(): void
    {
        $device = $this->createDevice(['serial_number' => 'SF2A_INGEST']);
        $teacher = $this->createTeacher('Fatema Begum', 'EMP-201');

        BiometricUserMapping::query()->create([
            'biometric_device_id' => null,
            'device_user_id' => '101',
            'teacher_id' => $teacher->id,
            'is_active' => true,
        ]);

        $batch1 = implode("\n", [
            "101\t2026-12-08 08:05:10\t0\t15\t0",
            "999\t2026-12-08 08:10:00\t0\t15\t0",
            "BROKEN_LINE_WITHOUT_TABS",
        ]);

        $this->call('POST', '/iclock/cdata?SN=SF2A_INGEST&table=ATTLOG', [], [], [], ['CONTENT_TYPE' => 'text/plain'], $batch1)
            ->assertOk()
            ->assertSee('OK: 2');

        // Mapped teacher punch is stored and processed in real time (Phase 3B hook)
        $this->assertDatabaseHas('biometric_raw_logs', [
            'serial_number' => 'SF2A_INGEST',
            'device_user_id' => '101',
            'teacher_id' => $teacher->id,
            'punch_state' => '0',
            'processing_status' => 'processed',
        ]);

        // Unknown user punch is stored as unmapped_user and does NOT auto-create a Teacher
        $this->assertDatabaseHas('biometric_raw_logs', [
            'serial_number' => 'SF2A_INGEST',
            'device_user_id' => '999',
            'teacher_id' => null,
            'processing_status' => 'unmapped_user',
        ]);
        $this->assertSame(1, Teacher::query()->count());

        // Retry with 1 duplicate line + 1 brand-new line -> duplicate skipped cleanly, new line accepted
        $batch2 = implode("\n", [
            "101\t2026-12-08 08:05:10\t0\t15\t0",
            "101\t2026-12-08 14:02:00\t1\t15\t0",
        ]);

        $this->call('POST', '/iclock/cdata?SN=SF2A_INGEST&table=ATTLOG', [], [], [], ['CONTENT_TYPE' => 'text/plain'], $batch2)
            ->assertOk()
            ->assertSee('OK: 1');

        $this->assertSame(3, BiometricRawLog::query()->count());

        // Non-ATTLOG table (OPERLOG) is acknowledged with OK without storing templates or raw punches
        $this->call('POST', '/iclock/cdata?SN=SF2A_INGEST&table=OPERLOG', [], [], [], ['CONTENT_TYPE' => 'text/plain'], "OPLOG 3\t1\t2026-12-08 08:00:00\t0\t0\t0\t0\n")
            ->assertOk()
            ->assertSee('OK');

        $this->assertSame(3, BiometricRawLog::query()->count());
    }

    public function test_mapping_resolution_device_priority_global_fallback_and_unique_global_scope(): void
    {
        $deviceA = $this->createDevice(['serial_number' => 'SF2A_DEV_A']);
        $deviceB = $this->createDevice(['serial_number' => 'SF2A_DEV_B']);
        $teacherGlobal = $this->createTeacher('Global Teacher', 'EMP-301');
        $teacherOverride = $this->createTeacher('Device A Override Teacher', 'EMP-302');

        // Global mapping for device_user_id = 55
        $globalMap = BiometricUserMapping::query()->create([
            'biometric_device_id' => null,
            'device_user_id' => '55',
            'teacher_id' => $teacherGlobal->id,
            'is_active' => true,
        ]);
        $this->assertSame('global', $globalMap->scope_key);

        // Duplicate global mapping for same device_user_id must fail unique constraint (SQLite & MySQL safe)
        $duplicateFailed = false;
        try {
            BiometricUserMapping::query()->create([
                'biometric_device_id' => null,
                'device_user_id' => '55',
                'teacher_id' => $teacherOverride->id,
                'is_active' => true,
            ]);
        } catch (QueryException) {
            $duplicateFailed = true;
        }
        $this->assertTrue($duplicateFailed, 'Duplicate global mapping must be rejected by scope_key unique constraint.');

        // Device-specific mapping on Device A overrides global mapping
        $deviceAMap = BiometricUserMapping::query()->create([
            'biometric_device_id' => $deviceA->id,
            'device_user_id' => '55',
            'teacher_id' => $teacherOverride->id,
            'is_active' => true,
        ]);
        $this->assertSame('device:' . $deviceA->id, $deviceAMap->scope_key);

        // Resolution: Device A gets device-specific teacher; Device B falls back to global teacher
        $resolvedA = BiometricUserMapping::resolveForDevice($deviceA->id, '55');
        $resolvedB = BiometricUserMapping::resolveForDevice($deviceB->id, '55');

        $this->assertSame($teacherOverride->id, $resolvedA?->teacher_id);
        $this->assertSame($teacherGlobal->id, $resolvedB?->teacher_id);

        // Cross-scope conflict detection reports the override
        $conflicts = BiometricUserMapping::findCrossScopeConflicts();
        $this->assertCount(1, $conflicts);
        $this->assertSame('55', $conflicts->first()['device_user_id']);
        $this->assertSame($teacherGlobal->id, $conflicts->first()['global_teacher_id']);
        $this->assertSame($teacherOverride->id, $conflicts->first()['device_teacher_id']);

        // End-to-end ADMS ingestion verifies Device A maps PIN 55 to teacherOverride and Device B maps PIN 55 to teacherGlobal
        $line = "55\t2026-12-08 08:00:00\t0\t15\t0\n";
        $this->call('POST', '/iclock/cdata?SN=SF2A_DEV_A&table=ATTLOG', [], [], [], ['CONTENT_TYPE' => 'text/plain'], $line)
            ->assertOk()
            ->assertSee('OK: 1');
        $this->call('POST', '/iclock/cdata?SN=SF2A_DEV_B&table=ATTLOG', [], [], [], ['CONTENT_TYPE' => 'text/plain'], $line)
            ->assertOk()
            ->assertSee('OK: 1');

        $this->assertDatabaseHas('biometric_raw_logs', [
            'serial_number' => 'SF2A_DEV_A',
            'device_user_id' => '55',
            'teacher_id' => $teacherOverride->id,
            'biometric_user_mapping_id' => $deviceAMap->id,
        ]);
        $this->assertDatabaseHas('biometric_raw_logs', [
            'serial_number' => 'SF2A_DEV_B',
            'device_user_id' => '55',
            'teacher_id' => $teacherGlobal->id,
            'biometric_user_mapping_id' => $globalMap->id,
        ]);
    }
}
