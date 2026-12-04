<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\User;
use App\Services\Attendance\AttendanceService;
use App\Services\Domain\PersonRegistry;
use Database\Seeders\BdClassesSeeder;
use Database\Seeders\BdSecondarySubjectsSeeder;
use Database\Seeders\CoreAccessSeeder;
use Database\Seeders\GradingSeeder;
use Database\Seeders\PermissionsSeeder;
use Database\Seeders\RolesSeeder;
use Database\Seeders\SchoolSettingsSeeder;
use Database\Seeders\StudyGroupsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VisualAttendanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        foreach ([RolesSeeder::class, PermissionsSeeder::class, CoreAccessSeeder::class, BdClassesSeeder::class, StudyGroupsSeeder::class, BdSecondarySubjectsSeeder::class, GradingSeeder::class, SchoolSettingsSeeder::class] as $s) {
            $this->seed($s);
        }
    }

    private function user(string $role, string $email): User
    {
        $u = User::create(['name' => $role, 'email' => $email, 'password' => 'secret123', 'is_active' => true]);
        $u->assignRole($role);

        return $u;
    }

    public function test_visual_attendance_is_restricted_to_super_admin_principal_and_headmaster(): void
    {
        foreach (['teacher', 'accountant', 'student'] as $role) {
            $u = $this->user($role, $role . '@x.test');
            $this->actingAs($u)->get(route('attendance.visual'))->assertForbidden();
            $this->actingAs($u)->post(route('attendance.holidays.store'), [
                'holiday_date' => '2026-12-16',
                'title' => 'Victory Day',
            ])->assertForbidden();
        }

        foreach (['super_admin', 'principal', 'head_teacher'] as $role) {
            $u = $this->user($role, $role . '@ok.test');
            $this->actingAs($u)->get(route('attendance.visual'))->assertOk();
        }
    }

    public function test_principal_sees_headmaster_and_teachers_while_headmaster_sees_only_regular_teachers(): void
    {
        $reg = new PersonRegistry();
        [$hmUser, $hm] = $reg->hireTeacher(['name' => 'Headmaster Karim', 'email' => 'hm@x.test', 'password' => 'secret123'], ['employee_no' => 'HM-1']);
        $hmUser->assignRole('head_teacher');

        [$tUser, $t] = $reg->hireTeacher(['name' => 'Subject Teacher Ali', 'email' => 'ali@x.test', 'password' => 'secret123'], ['employee_no' => 'T-1']);
        $tUser->assignRole('teacher');

        $pr = $this->user('principal', 'pr@x.test');
        $sa = $this->user('super_admin', 'sa@x.test');

        $this->actingAs($pr)->get(route('attendance.visual', ['date' => '2026-12-03']))
            ->assertOk()
            ->assertSee('Headmaster Karim')
            ->assertSee('Subject Teacher Ali');

        $this->actingAs($sa)->get(route('attendance.visual', ['date' => '2026-12-03']))
            ->assertOk()
            ->assertSee('Headmaster Karim')
            ->assertSee('Subject Teacher Ali');

        // Headmaster sees regular teacher Ali, not Headmaster Karim in the supervised list
        $this->actingAs($hmUser)->get(route('attendance.visual', ['date' => '2026-12-03']))
            ->assertOk()
            ->assertSee('Subject Teacher Ali')
            ->assertDontSee($hm->uid);

        // Headmaster cannot manually mark another head_teacher
        $this->actingAs($hmUser)->post(route('attendance.visual.mark'), [
            'person_type' => 'teacher',
            'person_id' => $hm->id,
            'date' => '2026-12-03',
        ])->assertForbidden();

        // Principal can mark headmaster present; headmaster can mark regular teacher present
        $this->actingAs($pr)->post(route('attendance.visual.mark'), [
            'person_type' => 'teacher',
            'person_id' => $hm->id,
            'date' => '2026-12-03',
        ])->assertSessionHas('status');

        $this->actingAs($hmUser)->post(route('attendance.visual.mark'), [
            'person_type' => 'teacher',
            'person_id' => $t->id,
            'date' => '2026-12-03',
        ])->assertSessionHas('status');

        $this->assertDatabaseHas('attendances', ['person_type' => 'teacher', 'person_id' => $hm->id, 'status' => 'present']);
        $this->assertDatabaseHas('attendances', ['person_type' => 'teacher', 'person_id' => $t->id, 'status' => 'present']);
    }

    public function test_kiosk_scan_works_for_teachers_and_students_and_holidays_pass_attendance(): void
    {
        $y = AcademicYear::create(['name' => '2026', 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'is_current' => true]);
        $sec = Section::firstOrCreate(['school_class_id' => SchoolClass::where('name', 'Class 10')->value('id'), 'name' => 'A']);

        $reg = new PersonRegistry();
        $stu = $reg->admitStudent(['name' => 'Nusrat'], ['academic_year_id' => $y->id, 'section_id' => $sec->id, 'roll_no' => 1]);
        [$tUser, $t] = $reg->hireTeacher(['name' => 'Teacher Mia', 'email' => 'mia@x.test', 'password' => 'secret123'], ['employee_no' => 'TM-1']);
        $tUser->assignRole('teacher');

        $hm = $this->user('head_teacher', 'hm2@x.test');

        // Scan teacher and student at gate kiosk
        $this->actingAs($hm)->post(route('attendance.scan'), ['uid' => $t->uid])->assertRedirect(route('attendance.kiosk'))->assertSessionHas('scan');
        $this->actingAs($hm)->post(route('attendance.scan'), ['uid' => $stu->uid])->assertRedirect(route('attendance.kiosk'))->assertSessionHas('scan');

        $this->actingAs($hm)->get(route('attendance.kiosk'))
            ->assertOk()
            ->assertSee('Teacher Mia')
            ->assertSee('Nusrat');

        // Weekly holiday (an unscanned Friday: 2026-12-11) passes attendance as Holiday instead of Absent
        $this->actingAs($hm)->get(route('attendance.visual', ['date' => '2026-12-11']))
            ->assertOk()
            ->assertSee('Weekly Holiday (Friday)');

        $friRows = (new AttendanceService())->sectionReport($sec->id, $y->id, '2026-12-11');
        $this->assertSame(['holiday'], array_column($friRows, 'status'));

        // Custom holiday (2026-12-16) stored by Headmaster passes attendance as Holiday
        $this->actingAs($hm)->post(route('attendance.holidays.store'), [
            'holiday_date' => '2026-12-16',
            'title' => 'Victory Day',
        ])->assertSessionHas('status');

        $this->actingAs($hm)->get(route('attendance.visual', ['date' => '2026-12-16']))
            ->assertOk()
            ->assertSee('Victory Day');

        $customRows = (new AttendanceService())->sectionReport($sec->id, $y->id, '2026-12-16');
        $this->assertSame(['holiday'], array_column($customRows, 'status'));
    }

    public function test_dedicated_attendance_scanner_account_has_only_scan_permission_and_flows_into_visual_attendance(): void
    {
        $y = AcademicYear::create(['name' => '2026', 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'is_current' => true]);
        $sec = Section::firstOrCreate(['school_class_id' => SchoolClass::where('name', 'Class 10')->value('id'), 'name' => 'A']);
        $stu = (new PersonRegistry())->admitStudent(['name' => 'Gate Student'], ['academic_year_id' => $y->id, 'section_id' => $sec->id, 'roll_no' => 1]);

        $scanner = $this->user('attendance_scanner', 'scanner@x.test');
        $pr = $this->user('principal', 'pr2@x.test');

        // Login/dashboard redirects scanner straight to attendance kiosk
        $this->actingAs($scanner)->get(route('dashboard'))->assertRedirect(route('attendance.kiosk'));
        $this->actingAs($scanner)->get(route('attendance.kiosk'))->assertOk()->assertDontSee('Notices');

        // Scanner cannot access any other module
        foreach (['students.index', 'teachers.index', 'fees.index', 'attendance.report', 'attendance.visual', 'scan', 'settings.edit', 'access.index', 'update.index'] as $r) {
            $this->actingAs($scanner)->get(route($r))->assertForbidden();
        }

        // Scanner scans student -> counted in DB -> visible on Principal's Visual Attendance
        $this->actingAs($scanner)->post(route('attendance.scan'), ['uid' => $stu->uid])
            ->assertRedirect(route('attendance.kiosk'))
            ->assertSessionHas('scan');

        $this->actingAs($pr)->get(route('attendance.visual', ['date' => today()->toDateString()]))
            ->assertOk()
            ->assertSee('Gate Student')
            ->assertSee('Present');
    }
}
