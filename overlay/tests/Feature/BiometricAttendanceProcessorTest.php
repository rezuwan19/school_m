<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AttendanceShift;
use App\Models\BiometricDevice;
use App\Models\BiometricRawLog;
use App\Models\BiometricUserMapping;
use App\Models\Setting;
use App\Models\Teacher;
use App\Models\TeacherLeave;
use App\Models\User;
use App\Services\Biometric\AttendanceRuleResolver;
use App\Services\Biometric\BiometricAttendanceProcessor;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class BiometricAttendanceProcessorTest extends TestCase
{
    use RefreshDatabase;

    private function createTeacher(string $name, string $employeeNo, ?int $shiftId = null): Teacher
    {
        $user = User::factory()->create(['name' => $name]);

        return Teacher::query()->create([
            'user_id' => $user->id,
            'employee_no' => $employeeNo,
            'designation' => 'Assistant Teacher',
            'is_active' => true,
            'status' => 'active',
            'attendance_shift_id' => $shiftId,
        ]);
    }

    private function createDevice(string $serial = 'SF2A_PROC_01'): BiometricDevice
    {
        return BiometricDevice::query()->create([
            'name' => 'Test SenseFace 2A',
            'serial_number' => $serial,
            'model' => 'ZKTeco SenseFace 2A',
            'protocol_mode' => 'ta_push',
            'is_enabled' => true,
        ]);
    }

    private function addRawPunch(
        BiometricDevice $device,
        ?Teacher $teacher,
        string $pin,
        string $timestamp,
        ?string $punchState = '0',
        ?int $mappingId = null
    ): BiometricRawLog {
        $rawLine = "{$pin}\t{$timestamp}\t" . ($punchState ?? '') . "\t15\t0";

        return BiometricRawLog::query()->create([
            'biometric_device_id' => $device->id,
            'serial_number' => $device->serial_number,
            'device_user_id' => $pin,
            'teacher_id' => $teacher?->id,
            'biometric_user_mapping_id' => $mappingId,
            'punched_at' => $timestamp,
            'received_at' => $timestamp,
            'punch_state' => $punchState,
            'verify_mode' => '15',
            'work_code' => '0',
            'raw_line' => $rawLine,
            'payload_hash' => BiometricRawLog::computePayloadHash($device->serial_number, $rawLine),
            'processing_status' => $teacher ? 'pending' : 'unmapped_user',
            'created_at' => now(),
        ]);
    }

    public function test_three_tier_precedence_and_nullable_column_fallthrough(): void
    {
        $resolver = app(AttendanceRuleResolver::class);
        $resolver->seedDefaultSettings();

        Setting::put('attendance.start_time', '08:00');
        Setting::put('attendance.late_after_minutes', '10');
        Setting::put('attendance.early_leave_minutes', '15');
        Setting::put('attendance.absent_cutoff_time', '12:00');
        Setting::put('attendance.min_punches', '2');
        Setting::put('attendance.half_day_minutes', '180');
        Setting::put('attendance.calculation_method', AttendanceRuleResolver::METHOD_PUNCH_STATE);

        $teacherNoShift = $this->createTeacher('Global Teacher', 'EMP-G1');

        // Tier 3: Global Settings fallback (no shifts exist)
        $rGlobal = $resolver->resolve($teacherNoShift, '2026-12-08');
        $this->assertSame('global_settings', $rGlobal['tier']);
        $this->assertNull($rGlobal['shift_id']);
        $this->assertSame('08:00', $rGlobal['start_time']);
        $this->assertSame(10, $rGlobal['late_after_minutes']);
        $this->assertSame(15, $rGlobal['early_leave_threshold_minutes']);
        $this->assertSame(180, $rGlobal['half_day_minutes']);

        // Tier 2: Default School Shift overrides Global, nullable fields fall through to Global
        $defaultShift = AttendanceShift::query()->create([
            'name' => 'Default Day Shift',
            'start_time' => '08:30',
            'end_time' => '14:30',
            'late_after_minutes' => 15,
            'early_leave_threshold_minutes' => null, // falls through to Global (15)
            'absent_cutoff_time' => '11:30',
            'min_punches' => null, // falls through to Global (2)
            'half_day_minutes' => 200,
            'calculation_method' => null, // falls through to Global
            'is_default' => true,
            'is_active' => true,
        ]);

        $rDefault = $resolver->resolve($teacherNoShift, '2026-12-08');
        $this->assertSame('default_shift', $rDefault['tier']);
        $this->assertSame($defaultShift->id, $rDefault['shift_id']);
        $this->assertSame('08:30', $rDefault['start_time']);
        $this->assertSame('14:30', $rDefault['end_time']);
        $this->assertSame(15, $rDefault['late_after_minutes']);
        $this->assertSame(15, $rDefault['early_leave_threshold_minutes']);
        $this->assertSame('11:30', $rDefault['absent_cutoff_time']);
        $this->assertSame(200, $rDefault['half_day_minutes']);

        // Tier 1: Teacher-Specific Shift overrides Default Shift; nullable columns fall through Tier 1 -> Tier 2 -> Tier 3
        $teacherShift = AttendanceShift::query()->create([
            'name' => 'Morning Lab Shift',
            'start_time' => '07:30',
            'end_time' => '13:00',
            'late_after_minutes' => 5,
            'early_leave_threshold_minutes' => null, // Tier 1 null -> Tier 2 null -> Tier 3 Global (15)
            'absent_cutoff_time' => null, // Tier 1 null -> Tier 2 Default Shift (11:30)
            'min_punches' => 1,
            'half_day_minutes' => null, // Tier 1 null -> Tier 2 Default Shift (200)
            'calculation_method' => AttendanceRuleResolver::METHOD_FIRST_IN_LAST_OUT,
            'is_default' => false,
            'is_active' => true,
        ]);

        $teacherCustom = $this->createTeacher('Custom Shift Teacher', 'EMP-C1', $teacherShift->id);
        $rTeacher = $resolver->resolve($teacherCustom, '2026-12-08');

        $this->assertSame('teacher_shift', $rTeacher['tier']);
        $this->assertSame($teacherShift->id, $rTeacher['shift_id']);
        $this->assertSame('07:30', $rTeacher['start_time']);
        $this->assertSame('13:00', $rTeacher['end_time']);
        $this->assertSame(5, $rTeacher['late_after_minutes']);
        $this->assertSame(15, $rTeacher['early_leave_threshold_minutes']);
        $this->assertSame('11:30', $rTeacher['absent_cutoff_time']);
        $this->assertSame(1, $rTeacher['min_punches']);
        $this->assertSame(200, $rTeacher['half_day_minutes']);
        $this->assertSame(AttendanceRuleResolver::METHOD_FIRST_IN_LAST_OUT, $rTeacher['calculation_method']);
    }

    public function test_single_grace_late_calculation_exact_cutoff_vs_one_minute_late(): void
    {
        $shift = AttendanceShift::query()->create([
            'name' => 'Standard Shift',
            'start_time' => '08:00',
            'end_time' => '14:00',
            'late_after_minutes' => 10,
            'is_default' => true,
            'is_active' => true,
        ]);

        $device = $this->createDevice();
        $tOnTime = $this->createTeacher('On Time Teacher', 'EMP-L1', $shift->id);
        $tLate = $this->createTeacher('Late Teacher', 'EMP-L2', $shift->id);

        // Exact late_cutoff (08:10:00) -> NOT late
        $this->addRawPunch($device, $tOnTime, '101', '2026-12-08 08:10:00', '0');
        // 1 minute past late_cutoff (08:11:00) -> late by 1 minute (no double grace)
        $this->addRawPunch($device, $tLate, '102', '2026-12-08 08:11:00', '0');

        $processor = app(BiometricAttendanceProcessor::class);
        $attOnTime = $processor->processTeacherDate($tOnTime, '2026-12-08');
        $attLate = $processor->processTeacherDate($tLate, '2026-12-08');

        $this->assertSame('present', $attOnTime->status);
        $this->assertFalse($attOnTime->is_late);
        $this->assertSame(0, $attOnTime->late_minutes);

        $this->assertSame('late', $attLate->status);
        $this->assertTrue($attLate->is_late);
        $this->assertSame(1, $attLate->late_minutes);
    }

    public function test_early_leave_break_overtime_and_half_day_calculations(): void
    {
        $shift = AttendanceShift::query()->create([
            'name' => 'Full Day',
            'start_time' => '08:00',
            'end_time' => '14:00',
            'late_after_minutes' => 10,
            'early_leave_threshold_minutes' => 15, // cutoff 13:45
            'half_day_minutes' => 240, // 4 hours
            'is_default' => true,
            'is_active' => true,
        ]);

        $device = $this->createDevice();
        $tEarly = $this->createTeacher('Early Half Day', 'EMP-EH1', $shift->id);
        $tBreakOt = $this->createTeacher('Break And OT', 'EMP-BO1', $shift->id);

        // Teacher 1: 08:00 IN, 11:30 OUT -> 210 worked mins (< 240 half-day) & 150 mins before 14:00 (< 13:45 threshold)
        $this->addRawPunch($device, $tEarly, '201', '2026-12-08 08:00:00', '0');
        $this->addRawPunch($device, $tEarly, '201', '2026-12-08 11:30:00', '1');

        // Teacher 2: 08:00 IN, 11:00 BREAK_OUT (2), 11:30 BREAK_IN (3), 14:05 OUT (1), 15:00 OT_IN (4), 16:30 OT_OUT (5)
        $this->addRawPunch($device, $tBreakOt, '202', '2026-12-08 08:00:00', '0');
        $this->addRawPunch($device, $tBreakOt, '202', '2026-12-08 11:00:00', '2');
        $this->addRawPunch($device, $tBreakOt, '202', '2026-12-08 11:30:00', '3');
        $this->addRawPunch($device, $tBreakOt, '202', '2026-12-08 14:05:00', '1');
        $this->addRawPunch($device, $tBreakOt, '202', '2026-12-08 15:00:00', '4');
        $this->addRawPunch($device, $tBreakOt, '202', '2026-12-08 16:30:00', '5');

        $processor = app(BiometricAttendanceProcessor::class);
        $attEarly = $processor->processTeacherDate($tEarly, '2026-12-08');
        $attBreakOt = $processor->processTeacherDate($tBreakOt, '2026-12-08');

        $this->assertTrue($attEarly->is_early_leave);
        $this->assertSame(150, $attEarly->early_leave_minutes);
        $this->assertTrue($attEarly->is_half_day);
        $this->assertSame('half_day', $attEarly->status);
        $this->assertSame(210, $attEarly->worked_minutes);

        $this->assertSame('present', $attBreakOt->status);
        $this->assertFalse($attBreakOt->is_early_leave);
        $this->assertFalse($attBreakOt->is_half_day);
        $this->assertSame(30, $attBreakOt->break_minutes);
        $this->assertSame(335, $attBreakOt->worked_minutes); // 365 gross - 30 break
        $this->assertSame(90, $attBreakOt->overtime_minutes);
    }

    public function test_rapid_tap_filtering_preserves_raw_logs_and_ignores_duplicate_taps(): void
    {
        Setting::put('attendance.min_gap_seconds', '60');
        Setting::put('attendance.checkout_after', '12:00');

        $device = $this->createDevice();
        $teacher = $this->createTeacher('Rapid Tap Teacher', 'EMP-RT1');

        // Two taps 20 seconds apart at 08:05, plus valid checkout at 14:00
        $this->addRawPunch($device, $teacher, '301', '2026-12-08 08:05:00', '0');
        $this->addRawPunch($device, $teacher, '301', '2026-12-08 08:05:20', '0');
        $this->addRawPunch($device, $teacher, '301', '2026-12-08 14:00:00', '1');

        $processor = app(BiometricAttendanceProcessor::class);
        $att = $processor->processTeacherDate($teacher, '2026-12-08');

        // Raw logs table must remain completely intact (all 3 rows preserved & audit-linked)
        $this->assertSame(3, BiometricRawLog::query()->where('teacher_id', $teacher->id)->count());
        $this->assertSame(3, BiometricRawLog::query()->where('attendance_id', $att->id)->whereNotNull('processed_at')->count());

        // Evaluation layer kept only 2 punches (08:05:00 and 14:00:00)
        $this->assertSame(2, $att->punch_count);
        $this->assertSame('2026-12-08 08:05:00', $att->check_in_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-08 14:00:00', $att->check_out_at->format('Y-m-d H:i:s'));
    }

    public function test_punch_state_fallbacks_orphan_checkout_and_first_in_last_out_mode(): void
    {
        Setting::put('attendance.start_time', '08:00');
        Setting::put('attendance.checkout_after', '12:00');
        Setting::put('attendance.min_gap_seconds', '60');

        $device = $this->createDevice();
        $processor = app(BiometricAttendanceProcessor::class);

        // 1) All-zero fallback: two state=0 punches where second is >= checkout_after (12:00)
        $tAllZero = $this->createTeacher('All Zero Teacher', 'EMP-AZ1');
        $this->addRawPunch($device, $tAllZero, '401', '2026-12-08 08:02:00', '0');
        $this->addRawPunch($device, $tAllZero, '401', '2026-12-08 14:10:00', '0');

        $attAllZero = $processor->processTeacherDate($tAllZero, '2026-12-08');
        $this->assertSame('2026-12-08 08:02:00', $attAllZero->check_in_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-08 14:10:00', $attAllZero->check_out_at->format('Y-m-d H:i:s'));
        $this->assertSame('present', $attAllZero->status);

        // 2) Orphan Check-Out: only state=1 exists -> check_in_at=null, incomplete_punch
        $tOrphan = $this->createTeacher('Orphan Out Teacher', 'EMP-OR1');
        $this->addRawPunch($device, $tOrphan, '402', '2026-12-08 14:05:00', '1');

        $attOrphan = $processor->processTeacherDate($tOrphan, '2026-12-08');
        $this->assertNull($attOrphan->check_in_at);
        $this->assertSame('2026-12-08 14:05:00', $attOrphan->check_out_at->format('Y-m-d H:i:s'));
        $this->assertTrue($attOrphan->is_incomplete_punch);
        $this->assertSame('incomplete_punch', $attOrphan->status);

        // 3) first_in_last_out mode ignores punch states completely
        $filoShift = AttendanceShift::query()->create([
            'name' => 'FILO Shift',
            'start_time' => '08:00',
            'end_time' => '14:00',
            'calculation_method' => AttendanceRuleResolver::METHOD_FIRST_IN_LAST_OUT,
            'is_active' => true,
        ]);
        $tFilo = $this->createTeacher('FILO Teacher', 'EMP-FL1', $filoShift->id);
        // Even if first punch has state=1 and last punch has state=0, FILO uses earliest -> IN, latest -> OUT
        $this->addRawPunch($device, $tFilo, '403', '2026-12-08 08:04:00', '1');
        $this->addRawPunch($device, $tFilo, '403', '2026-12-08 14:02:00', '0');

        $attFilo = $processor->processTeacherDate($tFilo, '2026-12-08');
        $this->assertSame('2026-12-08 08:04:00', $attFilo->check_in_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-08 14:02:00', $attFilo->check_out_at->format('Y-m-d H:i:s'));
        $this->assertSame('present', $attFilo->status);
    }

    public function test_retroactive_recalculation_when_unmapped_pin_is_later_mapped(): void
    {
        $device = $this->createDevice('SF2A_RETRO');
        $teacher = $this->createTeacher('Retro Teacher', 'EMP-RET1');

        // Unmapped punches arrive first via ADMS endpoint
        $batch = implode("\n", [
            "777\t2026-12-08 08:03:00\t0\t15\t0",
            "777\t2026-12-08 14:01:00\t1\t15\t0",
        ]);
        $this->call('POST', '/iclock/cdata?SN=SF2A_RETRO&table=ATTLOG', [], [], [], ['CONTENT_TYPE' => 'text/plain'], $batch)
            ->assertOk()
            ->assertSee('OK: 2');

        $this->assertDatabaseCount('attendances', 0);
        $this->assertSame(2, BiometricRawLog::query()->where('processing_status', 'unmapped_user')->count());

        // Later, admin maps PIN 777 to teacher and triggers retroactive link + recalculation
        $mapping = BiometricUserMapping::query()->create([
            'biometric_device_id' => $device->id,
            'device_user_id' => '777',
            'teacher_id' => $teacher->id,
            'is_active' => true,
        ]);

        $daysRecalculated = app(BiometricAttendanceProcessor::class)->linkAndRecalculateForMapping($mapping);
        $this->assertSame(1, $daysRecalculated);

        $att = Attendance::query()->where('person_type', 'teacher')->where('person_id', $teacher->id)->first();
        $this->assertNotNull($att);
        $this->assertSame('present', $att->status);
        $this->assertSame('2026-12-08 08:03:00', $att->check_in_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-08 14:01:00', $att->check_out_at->format('Y-m-d H:i:s'));

        // Raw logs now linked & marked processed
        $this->assertSame(2, BiometricRawLog::query()
            ->where('teacher_id', $teacher->id)
            ->where('attendance_id', $att->id)
            ->where('processing_status', 'processed')
            ->whereNotNull('processed_at')
            ->count());
    }

    public function test_manual_admin_override_is_protected_unless_forced(): void
    {
        $device = $this->createDevice();
        $teacher = $this->createTeacher('Manual Protected Teacher', 'EMP-MP1');

        $manual = Attendance::query()->create([
            'person_type' => 'teacher',
            'person_id' => $teacher->id,
            'attendance_date' => '2026-12-08',
            'check_in_at' => '2026-12-08 08:00:00',
            'status' => 'present',
            'source' => 'manual',
            'is_manual_override' => true,
            'override_note' => 'Approved by Principal',
        ]);

        // Late biometric punch arrives on the same date
        $this->addRawPunch($device, $teacher, '501', '2026-12-08 09:30:00', '0');

        $processor = app(BiometricAttendanceProcessor::class);

        // Automatic reprocessing ($force = false) MUST NOT overwrite the manual edit
        $result = $processor->processTeacherDate($teacher, '2026-12-08', false);
        $this->assertSame($manual->id, $result->id);
        $this->assertSame('present', $result->fresh()->status);
        $this->assertSame('2026-12-08 08:00:00', $result->fresh()->check_in_at->format('Y-m-d H:i:s'));
        $this->assertTrue($result->fresh()->is_manual_override);

        // Forced reprocessing ($force = true) recalculates from raw biometric punches
        $forced = $processor->processTeacherDate($teacher, '2026-12-08', true);
        $this->assertSame('late', $forced->status);
        $this->assertSame('2026-12-08 09:30:00', $forced->check_in_at->format('Y-m-d H:i:s'));
        $this->assertFalse($forced->is_manual_override);
    }

    public function test_daily_finalizer_handles_holidays_leaves_incomplete_punches_and_absents(): void
    {
        Setting::put('school.timezone', 'Asia/Dhaka');
        Setting::put('attendance.weekly_holidays', 'fri');
        Setting::put('attendance.start_time', '08:00');
        Setting::put('attendance.end_time', '14:00');
        Setting::put('attendance.checkout_after', '12:00');
        Setting::put('attendance.absent_cutoff_time', '12:00');
        Setting::put('attendance.min_punches', '2');

        $processor = app(BiometricAttendanceProcessor::class);

        $tLeave = $this->createTeacher('On Leave Teacher', 'EMP-F1');
        $tIncomplete = $this->createTeacher('Incomplete Punch Teacher', 'EMP-F2');
        $tAbsent = $this->createTeacher('Absent Teacher', 'EMP-F3');
        $tManual = $this->createTeacher('Manual Present Teacher', 'EMP-F4');

        // 1) Weekly holiday (2026-12-11 is a Friday) -> holiday, never absent
        $holidayCounts = $processor->finalizeDaily('2026-12-11', CarbonImmutable::parse('2026-12-11 16:00:00', 'Asia/Dhaka'));
        $this->assertSame(4, $holidayCounts['holiday']);
        $this->assertSame(0, $holidayCounts['absent']);
        $this->assertDatabaseHas('attendances', [
            'person_type' => 'teacher',
            'person_id' => $tAbsent->id,
            'attendance_date' => '2026-12-11',
            'status' => 'holiday',
        ]);

        // 2) Working day (2026-12-08 is a Tuesday)
        TeacherLeave::query()->create([
            'teacher_id' => $tLeave->id,
            'leave_date' => '2026-12-08',
            'leave_type' => 'casual',
        ]);

        // Checked in only, no check-out
        Attendance::query()->create([
            'person_type' => 'teacher',
            'person_id' => $tIncomplete->id,
            'attendance_date' => '2026-12-08',
            'check_in_at' => '2026-12-08 08:02:00',
            'check_out_at' => null,
            'status' => 'present',
            'source' => 'biometric',
        ]);

        // Manual override must be skipped by finalizer
        Attendance::query()->create([
            'person_type' => 'teacher',
            'person_id' => $tManual->id,
            'attendance_date' => '2026-12-08',
            'check_in_at' => '2026-12-08 08:00:00',
            'check_out_at' => null,
            'status' => 'present',
            'source' => 'manual',
            'is_manual_override' => true,
        ]);

        // Before absent_cutoff_time (11:30): absent teacher should NOT be marked absent yet
        $beforeCutoff = $processor->finalizeDaily('2026-12-08', CarbonImmutable::parse('2026-12-08 11:30:00', 'Asia/Dhaka'));
        $this->assertSame(1, $beforeCutoff['leave']);
        $this->assertSame(0, $beforeCutoff['absent']);
        $this->assertSame(0, $beforeCutoff['incomplete_punch']);
        $this->assertSame(1, $beforeCutoff['skipped_manual']);

        // After shift end & absent_cutoff_time (15:00): absent + incomplete_punch finalized
        $afterShift = $processor->finalizeDaily('2026-12-08', CarbonImmutable::parse('2026-12-08 15:00:00', 'Asia/Dhaka'));
        $this->assertSame(1, $afterShift['absent']);
        $this->assertSame(1, $afterShift['incomplete_punch']);
        $this->assertSame(1, $afterShift['skipped_manual']);

        $this->assertDatabaseHas('attendances', [
            'person_type' => 'teacher',
            'person_id' => $tLeave->id,
            'attendance_date' => '2026-12-08',
            'status' => 'leave',
        ]);
        $this->assertDatabaseHas('attendances', [
            'person_type' => 'teacher',
            'person_id' => $tIncomplete->id,
            'attendance_date' => '2026-12-08',
            'status' => 'incomplete_punch',
            'is_incomplete_punch' => true,
        ]);
        $this->assertDatabaseHas('attendances', [
            'person_type' => 'teacher',
            'person_id' => $tAbsent->id,
            'attendance_date' => '2026-12-08',
            'status' => 'absent',
        ]);
        $this->assertDatabaseHas('attendances', [
            'person_type' => 'teacher',
            'person_id' => $tManual->id,
            'attendance_date' => '2026-12-08',
            'status' => 'present',
        ]);

        // Artisan command executes cleanly
        $exit = Artisan::call('attendance:finalize-daily', ['--date' => '2026-12-08']);
        $this->assertSame(0, $exit);
    }

    public function test_barcode_scan_handles_system_absent_row_without_500_and_restores_incomplete_punch_on_checkout(): void
    {
        Setting::put('attendance.start_time', '09:00');
        Setting::put('attendance.late_after_minutes', '10');
        Setting::put('attendance.checkout_after', '12:00');
        Setting::put('attendance.min_gap_seconds', '60');

        $svc = app(\App\Services\Attendance\AttendanceService::class);
        $tz = new \DateTimeZone('Asia/Dhaka');

        // 1) Teacher marked system 'absent' with check_in_at = null -> scanning must NOT throw 500
        $tAbsent = $this->createTeacher('Abdul Hannan', 'EMP-ABS-1');
        Attendance::query()->create([
            'person_type' => 'teacher',
            'person_id' => $tAbsent->id,
            'attendance_date' => '2026-12-09',
            'check_in_at' => null,
            'check_out_at' => null,
            'status' => 'absent',
            'source' => 'system',
        ]);

        $resIn = $svc->scan($tAbsent->uid, null, new \DateTimeImmutable('2026-12-09 12:30:00', $tz));
        $this->assertTrue($resIn['ok']);
        $attAbsent = Attendance::query()->where('person_type', 'teacher')->where('person_id', $tAbsent->id)->firstOrFail();
        $this->assertSame('late', $attAbsent->status);
        $this->assertSame('2026-12-09 12:30:00', $attAbsent->check_in_at->format('Y-m-d H:i:s'));

        // 2) Teacher flagged 'incomplete_punch' scans out later -> status must restore to 'present' and is_incomplete_punch = false
        $tInc = $this->createTeacher('Bidhan Chandra', 'EMP-INC-1');
        Attendance::query()->create([
            'person_type' => 'teacher',
            'person_id' => $tInc->id,
            'attendance_date' => '2026-12-09',
            'check_in_at' => '2026-12-09 08:52:00',
            'check_out_at' => null,
            'status' => 'incomplete_punch',
            'is_incomplete_punch' => true,
            'source' => 'scan',
        ]);

        $resOut = $svc->scan($tInc->uid, null, new \DateTimeImmutable('2026-12-09 16:43:00', $tz));
        $this->assertTrue($resOut['ok']);
        $attInc = Attendance::query()->where('person_type', 'teacher')->where('person_id', $tInc->id)->firstOrFail();
        $this->assertSame('present', $attInc->status);
        $this->assertFalse($attInc->is_incomplete_punch);
        $this->assertSame('2026-12-09 16:43:00', $attInc->check_out_at->format('Y-m-d H:i:s'));
    }
}
