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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class BiometricAdminUiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $regularTeacherUser;
    private Teacher $teacherA;
    private Teacher $teacherB;

    protected function setUp(): void
    {
        parent::setUp();

        Permission::findOrCreate('management.settings');
        Permission::findOrCreate('attendance.view');

        $adminRole = Role::findOrCreate('super_admin');
        $adminRole->syncPermissions(['management.settings', 'attendance.view']);

        $teacherRole = Role::findOrCreate('teacher');
        $teacherRole->syncPermissions([]);

        $this->admin = User::factory()->create(['name' => 'School Super Admin', 'is_active' => true]);
        $this->admin->assignRole($adminRole);

        $this->regularTeacherUser = User::factory()->create(['name' => 'Teacher One', 'is_active' => true]);
        $this->regularTeacherUser->assignRole($teacherRole);

        $this->teacherA = Teacher::query()->create([
            'user_id' => $this->regularTeacherUser->id,
            'employee_no' => 'EMP-UI-01',
            'designation' => 'Senior Teacher',
            'is_active' => true,
            'status' => 'active',
        ]);

        $userB = User::factory()->create(['name' => 'Teacher Two', 'is_active' => true]);
        $userB->assignRole($teacherRole);
        $this->teacherB = Teacher::query()->create([
            'user_id' => $userB->id,
            'employee_no' => 'EMP-UI-02',
            'designation' => 'Assistant Teacher',
            'is_active' => true,
            'status' => 'active',
        ]);
    }

    public function test_authorization_guard_blocks_guests_and_non_admin_users(): void
    {
        $routes = [
            route('admin.biometric.devices.index'),
            route('admin.biometric.mappings.index'),
            route('admin.attendance.shifts.index'),
            route('admin.attendance.leaves.index'),
            route('admin.biometric.raw_logs.index'),
        ];

        foreach ($routes as $url) {
            // Guest redirected to login
            $this->get($url)->assertRedirect(route('login'));
        }

        foreach ($routes as $url) {
            // Non-admin teacher forbidden
            $this->actingAs($this->regularTeacherUser)->get($url)->assertForbidden();
        }

        foreach ($routes as $url) {
            // Authorized admin succeeds
            $this->actingAs($this->admin)->get($url)->assertOk();
        }
    }

    public function test_device_crud_toggle_token_rotation_and_online_offline_rendering(): void
    {
        Setting::put('attendance.device_offline_minutes', '10');

        // Create device
        $this->actingAs($this->admin)
            ->post(route('admin.biometric.devices.store'), [
                'name' => 'Main Gate Terminal',
                'serial_number' => 'sf2a_ui_01',
                'location' => 'Main Gate',
                'model' => 'ZKTeco SenseFace 2A',
            ])
            ->assertRedirect();

        $device = BiometricDevice::query()->where('serial_number', 'SF2A_UI_01')->firstOrFail();
        $this->assertTrue($device->is_enabled);

        // Online rendering (last_seen_at 2 min ago)
        $device->forceFill(['last_seen_at' => now()->subMinutes(2), 'ip_address' => '192.168.0.50'])->save();
        $this->actingAs($this->admin)
            ->get(route('admin.biometric.devices.index'))
            ->assertOk()
            ->assertSee('Main Gate Terminal')
            ->assertSee('SF2A_UI_01')
            ->assertSee('Online');

        // Offline rendering (last_seen_at 25 min ago)
        $device->forceFill(['last_seen_at' => now()->subMinutes(25)])->save();
        $this->actingAs($this->admin)
            ->get(route('admin.biometric.devices.index'))
            ->assertOk()
            ->assertSee('Offline');

        // Toggle disabled
        $this->actingAs($this->admin)
            ->post(route('admin.biometric.devices.toggle', $device->id))
            ->assertRedirect();
        $this->assertFalse($device->fresh()->is_enabled);

        // Rotate token
        $this->actingAs($this->admin)
            ->post(route('admin.biometric.devices.rotate_token', $device->id))
            ->assertRedirect()
            ->assertSessionHas('rotated_token_value');
        $this->assertNotNull($device->fresh()->push_token);
    }

    public function test_pin_mapping_and_one_click_retroactive_processing_of_unmapped_logs(): void
    {
        $device = BiometricDevice::query()->create([
            'name' => 'Lobby SenseFace',
            'serial_number' => 'SF2A_MAP_UI',
            'is_enabled' => true,
        ]);

        // Unmapped raw punches arrive via ADMS
        $batch = implode("\n", [
            "888\t2026-12-08 08:04:00\t0\t15\t0",
            "888\t2026-12-08 14:02:00\t1\t15\t0",
        ]);
        $this->call('POST', '/iclock/cdata?SN=SF2A_MAP_UI&table=ATTLOG', [], [], [], ['CONTENT_TYPE' => 'text/plain'], $batch)
            ->assertOk()
            ->assertSee('OK: 2');

        // Unmapped PIN appears in mappings UI
        $this->actingAs($this->admin)
            ->get(route('admin.biometric.mappings.index'))
            ->assertOk()
            ->assertSee('Unmapped Device PINs Detected')
            ->assertSee('888');

        // One-click Map & Process Retroactively
        $this->actingAs($this->admin)
            ->post(route('admin.biometric.mappings.store'), [
                'biometric_device_id' => $device->id,
                'device_user_id' => '888',
                'teacher_id' => $this->teacherA->id,
                'reprocess_retroactive' => '1',
            ])
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertDatabaseHas('biometric_user_mappings', [
            'scope_key' => 'device:' . $device->id,
            'device_user_id' => '888',
            'teacher_id' => $this->teacherA->id,
        ]);

        // Attendance was retroactively created and raw logs marked processed
        $this->assertDatabaseHas('attendances', [
            'person_type' => 'teacher',
            'person_id' => $this->teacherA->id,
            'attendance_date' => '2026-12-08',
            'status' => 'present',
            'source' => 'biometric',
        ]);
        $this->assertSame(0, BiometricRawLog::query()->where('processing_status', 'unmapped_user')->count());
    }

    public function test_shift_crud_single_default_enforcement_and_teacher_assignment(): void
    {
        // Create Shift 1 as default with nullable overrides left blank
        $this->actingAs($this->admin)
            ->post(route('admin.attendance.shifts.store'), [
                'name' => 'Morning Shift',
                'start_time' => '08:00',
                'end_time' => '14:00',
                'is_default' => '1',
                'is_active' => '1',
            ])
            ->assertRedirect();

        $shift1 = AttendanceShift::query()->where('name', 'Morning Shift')->firstOrFail();
        $this->assertTrue($shift1->is_default);
        $this->assertNull($shift1->late_after_minutes);

        // Create Shift 2 as new default -> Shift 1 must lose is_default automatically
        $this->actingAs($this->admin)
            ->post(route('admin.attendance.shifts.store'), [
                'name' => 'Day Shift',
                'start_time' => '09:00',
                'end_time' => '15:00',
                'late_after_minutes' => '15',
                'early_leave_minutes' => '20',
                'is_default' => '1',
                'is_active' => '1',
            ])
            ->assertRedirect();

        $shift2 = AttendanceShift::query()->where('name', 'Day Shift')->firstOrFail();
        $this->assertTrue($shift2->is_default);
        $this->assertSame(20, $shift2->early_leave_threshold_minutes);
        $this->assertFalse($shift1->fresh()->is_default);

        // Assign teachers to Shift 1
        $this->actingAs($this->admin)
            ->post(route('admin.attendance.shifts.assign'), [
                'attendance_shift_id' => $shift1->id,
                'teacher_ids' => [$this->teacherA->id, $this->teacherB->id],
            ])
            ->assertRedirect();

        $this->assertSame($shift1->id, $this->teacherA->fresh()->attendance_shift_id);
        $this->assertSame($shift1->id, $this->teacherB->fresh()->attendance_shift_id);

        // Shifts view clearly shows inheritance text
        $this->actingAs($this->admin)
            ->get(route('admin.attendance.shifts.index'))
            ->assertOk()
            ->assertSee('Morning Shift')
            ->assertSee('Inherits');
    }

    public function test_teacher_leave_crud_syncs_attendance_and_respects_manual_override(): void
    {
        // 1) Normal teacher: creating leave syncs attendance to 'leave'
        $this->actingAs($this->admin)
            ->post(route('admin.attendance.leaves.store'), [
                'teacher_id' => $this->teacherA->id,
                'leave_date' => '2026-12-08',
                'leave_type' => 'sick',
                'reason' => 'Fever',
            ])
            ->assertRedirect();

        $leaveA = TeacherLeave::query()->where('teacher_id', $this->teacherA->id)->firstOrFail();
        $this->assertSame($this->admin->id, $leaveA->approved_by);

        $this->assertDatabaseHas('attendances', [
            'person_type' => 'teacher',
            'person_id' => $this->teacherA->id,
            'attendance_date' => '2026-12-08',
            'status' => 'leave',
        ]);

        // Deleting leave removes the system leave attendance and re-evaluates
        $this->actingAs($this->admin)
            ->delete(route('admin.attendance.leaves.destroy', $leaveA->id))
            ->assertRedirect();

        $this->assertDatabaseMissing('teacher_leaves', ['id' => $leaveA->id]);
        $this->assertDatabaseMissing('attendances', [
            'person_type' => 'teacher',
            'person_id' => $this->teacherA->id,
            'attendance_date' => '2026-12-08',
            'status' => 'leave',
        ]);

        // 2) Manual override active on Teacher B -> leave saved, but manual attendance preserved
        Attendance::query()->create([
            'person_type' => 'teacher',
            'person_id' => $this->teacherB->id,
            'attendance_date' => '2026-12-08',
            'check_in_at' => '2026-12-08 08:00:00',
            'status' => 'present',
            'source' => 'manual',
            'is_manual_override' => true,
        ]);

        $this->actingAs($this->admin)
            ->post(route('admin.attendance.leaves.store'), [
                'teacher_id' => $this->teacherB->id,
                'leave_date' => '2026-12-08',
                'leave_type' => 'casual',
            ])
            ->assertRedirect()
            ->assertSessionHas('status', fn ($msg) => str_contains($msg, 'manual override'));

        $this->assertDatabaseHas('attendances', [
            'person_type' => 'teacher',
            'person_id' => $this->teacherB->id,
            'attendance_date' => '2026-12-08',
            'status' => 'present',
            'is_manual_override' => true,
        ]);
    }

    public function test_raw_logs_filtering_recalculation_global_settings_and_report_badges(): void
    {
        $device = BiometricDevice::query()->create([
            'name' => 'Staff Room Terminal',
            'serial_number' => 'SF2A_RAW_UI',
            'is_enabled' => true,
        ]);

        BiometricUserMapping::query()->create([
            'biometric_device_id' => null,
            'device_user_id' => '555',
            'teacher_id' => $this->teacherA->id,
            'is_active' => true,
        ]);

        // Update global biometric Tier-3 settings via existing /settings page
        $this->actingAs($this->admin)
            ->post(route('settings.update'), [
                'attendance_start_time' => '08:00',
                'attendance_late_after_minutes' => '10',
                'attendance_early_leave_minutes' => '20',
                'attendance_absent_cutoff_time' => '11:30',
                'attendance_min_punches' => '2',
                'attendance_half_day_minutes' => '180',
                'attendance_calculation_method' => 'punch_state_first_in_last_out',
                'attendance_device_offline_minutes' => '12',
            ])
            ->assertRedirect();

        $this->assertSame('20', Setting::get('attendance.early_leave_minutes'));
        $this->assertSame('11:30', Setting::get('attendance.absent_cutoff_time'));
        $this->assertSame('12', Setting::get('attendance.device_offline_minutes'));

        // Send a late punch via ADMS (08:25 -> 15 min late after 08:10)
        $this->call('POST', '/iclock/cdata?SN=SF2A_RAW_UI&table=ATTLOG', [], [], [], ['CONTENT_TYPE' => 'text/plain'], "555\t2026-12-08 08:25:00\t0\t15\t0\n")
            ->assertOk()
            ->assertSee('OK: 1');

        // Raw logs page filters cleanly
        $this->actingAs($this->admin)
            ->get(route('admin.biometric.raw_logs.index', [
                'teacher_id' => $this->teacherA->id,
                'punch_state' => '0',
                'processing_status' => 'processed',
            ]))
            ->assertOk()
            ->assertSee('555')
            ->assertSee('Teacher One');

        // Attendance report renders biometric Late +15m badge cleanly
        $this->actingAs($this->admin)
            ->get(route('attendance.report', ['date' => '2026-12-08']))
            ->assertOk()
            ->assertSee('Late +15m');

        // Manual override protected during normal recalculate, overwritten when force=1
        $att = Attendance::query()->where('person_type', 'teacher')->where('person_id', $this->teacherA->id)->firstOrFail();
        $att->update(['status' => 'present', 'late_minutes' => 0, 'is_manual_override' => true]);

        $this->actingAs($this->admin)
            ->post(route('admin.biometric.raw_logs.recalculate'), [
                'teacher_id' => $this->teacherA->id,
                'from_date' => '2026-12-08',
                'to_date' => '2026-12-08',
            ])
            ->assertRedirect();
        $this->assertSame('present', $att->fresh()->status);

        $this->actingAs($this->admin)
            ->post(route('admin.biometric.raw_logs.recalculate'), [
                'teacher_id' => $this->teacherA->id,
                'from_date' => '2026-12-08',
                'to_date' => '2026-12-08',
                'force' => '1',
            ])
            ->assertRedirect();
        $this->assertSame('late', $att->fresh()->status);
        $this->assertSame(15, $att->fresh()->late_minutes);
    }
}
