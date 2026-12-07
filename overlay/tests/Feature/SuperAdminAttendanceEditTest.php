<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\User;
use App\Services\Domain\PersonRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SuperAdminAttendanceEditTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;
    private User $principal;

    protected function setUp(): void
    {
        parent::setUp();

        Permission::findOrCreate('attendance.view');
        $saRole = Role::findOrCreate('super_admin');
        $saRole->syncPermissions(Permission::all());
        $pRole = Role::findOrCreate('principal');
        $pRole->syncPermissions(Permission::all());

        $this->superAdmin = User::factory()->create(['is_active' => true]);
        $this->superAdmin->assignRole('super_admin');

        $this->principal = User::factory()->create(['is_active' => true]);
        $this->principal->assignRole('principal');
    }

    public function test_only_super_admin_can_edit_time_clear_checkout_and_delete_attendance(): void
    {
        [, $teacher] = (new PersonRegistry())->hireTeacher(
            ['name' => 'Test Teacher', 'email' => 'tt@school.test', 'password' => 'Secret123!'],
            ['employee_no' => 'T-501']
        );

        $att = Attendance::create([
            'person_type' => 'teacher',
            'person_id' => $teacher->id,
            'attendance_date' => '2026-12-06',
            'check_in_at' => '2026-12-06 10:00:00',
            'check_out_at' => '2026-12-06 12:15:00',
            'status' => 'late',
            'source' => 'scan',
        ]);

        // Principal cannot edit or delete attendance records
        $this->actingAs($this->principal)->put(route('attendance.records.update', $att->id), [
            'status' => 'present',
            'check_in_time' => '09:00',
        ])->assertForbidden();

        $this->actingAs($this->principal)->delete(route('attendance.records.destroy', $att->id))
            ->assertForbidden();

        // Super Admin fixes 10:00 late -> 09:00 present and clears accidental check_out
        $this->actingAs($this->superAdmin)->put(route('attendance.records.update', $att->id), [
            'status' => 'present',
            'check_in_time' => '09:00',
            'clear_check_out' => '1',
        ])->assertRedirect();

        $att->refresh();
        $this->assertSame('present', $att->status);
        $this->assertSame('2026-12-06 09:00:00', $att->check_in_at->format('Y-m-d H:i:s'));
        $this->assertNull($att->check_out_at);

        // Super Admin deletes duplicate/mistaken record
        $this->actingAs($this->superAdmin)->delete(route('attendance.records.destroy', $att->id))
            ->assertRedirect();

        $this->assertDatabaseMissing('attendances', ['id' => $att->id]);
    }

    public function test_super_admin_auto_status_recalculates_present_or_late_from_edited_time(): void
    {
        \App\Models\Setting::put('attendance.start_time', '09:00');
        \App\Models\Setting::put('attendance.late_after_minutes', '10');

        [, $teacher] = (new PersonRegistry())->hireTeacher(
            ['name' => 'Auto Time Teacher', 'email' => 'auto@school.test', 'password' => 'Secret123!'],
            ['employee_no' => 'T-502']
        );

        $att = Attendance::create([
            'person_type' => 'teacher',
            'person_id' => $teacher->id,
            'attendance_date' => '2026-12-06',
            'check_in_at' => '2026-12-06 10:00:00',
            'status' => 'late',
            'source' => 'scan',
        ]);

        // Edit time to 08:40 with status=auto -> automatically becomes 'present'
        $this->actingAs($this->superAdmin)->put(route('attendance.records.update', $att->id), [
            'status' => 'auto',
            'check_in_time' => '08:40',
        ])->assertRedirect();

        $this->assertSame('present', $att->fresh()->status);

        // Edit time to 09:30 with status=auto -> automatically becomes 'late'
        $this->actingAs($this->superAdmin)->put(route('attendance.records.update', $att->id), [
            'status' => 'auto',
            'check_in_time' => '09:30',
        ])->assertRedirect();

        $this->assertSame('late', $att->fresh()->status);
    }
}
