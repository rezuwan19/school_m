<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\User;
use App\Services\Domain\PersonRegistry;
use Database\Seeders\CoreAccessSeeder;
use Database\Seeders\PermissionsSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeacherAttendancePrivacyAndScannerTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([RolesSeeder::class, PermissionsSeeder::class, CoreAccessSeeder::class] as $s) {
            $this->seed($s);
        }

        $this->superAdmin = User::create([
            'name' => 'Main Super Admin',
            'email' => 'sa@school.test',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);
        $this->superAdmin->assignRole('super_admin');
    }

    public function test_assistant_teacher_only_sees_own_attendance_cannot_see_others_and_cannot_scan_unless_super_admin_selects_them(): void
    {
        $reg = new PersonRegistry();

        [$uTeacherA, $teacherA] = $reg->hireTeacher(
            ['name' => 'Assistant Teacher Alpha', 'email' => 'alpha@school.test', 'password' => '01711111111', 'phone' => '01711111111'],
            ['employee_no' => '10101', 'designation' => 'Assistant Teacher', 'joined_on' => today()->subDays(10)->toDateString()]
        );
        $uTeacherA->assignRole('teacher');

        [$uTeacherB, $teacherB] = $reg->hireTeacher(
            ['name' => 'Colleague Friend Beta', 'email' => 'beta@school.test', 'password' => '01722222222', 'phone' => '01722222222'],
            ['employee_no' => '10102', 'designation' => 'Assistant Teacher', 'joined_on' => today()->subDays(10)->toDateString()]
        );
        $uTeacherB->assignRole('teacher');

        $todayStr = today()->toDateString();

        Attendance::create([
            'person_type' => 'teacher',
            'person_id' => $teacherA->id,
            'attendance_date' => $todayStr,
            'check_in_at' => $todayStr . ' 08:45:00',
            'check_out_at' => $todayStr . ' 14:15:00',
            'status' => 'present',
            'source' => 'scan',
        ]);

        Attendance::create([
            'person_type' => 'teacher',
            'person_id' => $teacherB->id,
            'attendance_date' => $todayStr,
            'check_in_at' => $todayStr . ' 09:35:00',
            'status' => 'late',
            'source' => 'scan',
        ]);

        // 1. Teacher Alpha logs in -> Dashboard shows ONLY Alpha's own attendance, NEVER Beta's, and NO Attendance scan link!
        $dash = $this->actingAs($uTeacherA)->get(route('dashboard'));
        $dash->assertOk()
            ->assertSee('My Recent Attendance')
            ->assertSee('08:45 AM')
            ->assertSee('02:15 PM')
            ->assertDontSee('Teacher &amp; Staff Attendance Today', false)
            ->assertDontSee('Colleague Friend Beta')
            ->assertDontSee('09:35 AM')
            ->assertDontSee('Attendance scan');

        // 2. Teacher Alpha opens /my-attendance -> sees own daily times, zero info about Beta
        $mine = $this->actingAs($uTeacherA)->get(route('attendance.mine'));
        $mine->assertOk()
            ->assertSee('Assistant Teacher Alpha')
            ->assertSee('08:45 AM')
            ->assertSee('02:15 PM')
            ->assertDontSee('Colleague Friend Beta')
            ->assertDontSee('09:35 AM');

        // 3. Non-class-teacher visiting /attendance redirects cleanly to /my-attendance
        $this->actingAs($uTeacherA)->get(route('attendance.report'))
            ->assertRedirect(route('attendance.mine'));

        // 4. Teacher Alpha CANNOT open /attendance/scan or scan Friend Beta's attendance (403 Forbidden!)
        $this->actingAs($uTeacherA)->get(route('attendance.kiosk'))->assertForbidden();
        $this->actingAs($uTeacherA)->post(route('attendance.scan'), ['uid' => $teacherB->uid])->assertForbidden();

        // 5. Super Admin DOES see all teachers' attendance on Dashboard
        $this->actingAs($this->superAdmin)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Assistant Teacher Alpha')
            ->assertSee('Colleague Friend Beta');

        // 6. Super Admin explicitly selects Teacher Alpha as an Authorized Attendance Scanner
        $this->actingAs($this->superAdmin)->post(route('access.scanner_users.sync'), [
            'scanner_user_ids' => [$uTeacherA->id],
        ])->assertRedirect();

        // Friend Beta still has 403 Forbidden on /attendance/scan!
        $this->actingAs($uTeacherB->fresh())->get(route('attendance.kiosk'))->assertForbidden();

        // Selected Teacher Alpha CAN open /attendance/scan, CANNOT scan their own ID, CAN scan others at gate
        $this->actingAs($uTeacherA->fresh())->get(route('attendance.kiosk'))->assertOk();

        $this->actingAs($uTeacherA->fresh())->post(route('attendance.scan'), ['uid' => $teacherA->uid])
            ->assertRedirect(route('attendance.kiosk'));
        $this->assertFalse(session('scan')['ok']);
        $this->assertStringContainsString('cannot scan your own', session('scan')['message']);

        // Super Admin revokes Alpha's scanner access -> Alpha immediately gets 403 again
        $this->actingAs($this->superAdmin)->post(route('teachers.scanner_access', $teacherA->uid), [])
            ->assertRedirect();
        $this->actingAs($uTeacherA->fresh())->get(route('attendance.kiosk'))->assertForbidden();
    }
}
