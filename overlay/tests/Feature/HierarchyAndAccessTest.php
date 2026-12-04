<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Teacher;
use App\Models\User;
use App\Services\Attendance\AttendanceService;
use App\Services\Domain\PersonRegistry;
use App\Services\Fees\FeeService;
use App\Services\Fees\FeeType;
use Database\Seeders\BdClassesSeeder;
use Database\Seeders\BdSecondarySubjectsSeeder;
use Database\Seeders\CoreAccessSeeder;
use Database\Seeders\GradingSeeder;
use Database\Seeders\PermissionsSeeder;
use Database\Seeders\RolesSeeder;
use Database\Seeders\StudyGroupsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HierarchyAndAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        foreach ([RolesSeeder::class, PermissionsSeeder::class, CoreAccessSeeder::class, BdClassesSeeder::class, StudyGroupsSeeder::class, BdSecondarySubjectsSeeder::class, GradingSeeder::class] as $s) {
            $this->seed($s);
        }
    }

    private function user(string $role, string $email): User
    {
        $u = User::create(['name' => $role, 'email' => $email, 'password' => 'secret123', 'is_active' => true]);
        $u->assignRole($role);

        return $u;
    }

    public function test_super_admin_controls_principal_and_head_teacher_permissions(): void
    {
        $super = $this->user('super_admin', 'sa@x.test');
        $principal = $this->user('principal', 'pr@x.test');
        $head = $this->user('head_teacher', 'ht@x.test');

        $this->actingAs($principal)->get(route('access.index'))->assertForbidden();
        $this->actingAs($head)->get(route('access.index'))->assertForbidden();
        $this->actingAs($super)->get(route('access.index'))->assertOk()->assertSee('Principal (2nd Admin)');

        // Revoke teachers.manage from principal
        $this->actingAs($super)->post(route('access.update'), [
            'permissions' => [
                'principal' => ['students.view', 'fees.invoice'],
                'head_teacher' => ['students.view', 'students.create', 'attendance.view'],
                'accountant' => ['fees.collect', 'fees.invoice'],
                'teacher' => ['students.view'],
            ],
        ])->assertSessionHas('status');

        $this->actingAs($principal->fresh())->get(route('teachers.index'))->assertForbidden();

        // Grant teachers.manage back to principal
        $this->actingAs($super)->post(route('access.update'), [
            'permissions' => [
                'principal' => ['students.view', 'fees.invoice', 'teachers.manage'],
            ],
        ])->assertSessionHas('status');

        $this->actingAs($principal->fresh())->get(route('teachers.index'))->assertOk();
    }

    public function test_teacher_hierarchy_creation_and_head_teacher_appointment(): void
    {
        $principal = $this->user('principal', 'pr@x.test');

        $this->actingAs($principal)->post(route('teachers.store'), [
            'name' => 'Headmaster Rahman',
            'email' => 'hm@x.test',
            'password' => 'secret123',
            'employee_no' => 'HM-01',
            'role' => 'head_teacher',
        ])->assertSessionHas('status');

        $hmUser = User::where('email', 'hm@x.test')->firstOrFail();
        $this->assertTrue($hmUser->hasRole('head_teacher'));

        // Head teacher can create a regular teacher, but cannot appoint another head_teacher
        $this->actingAs($hmUser)->post(route('teachers.store'), [
            'name' => 'Junior Teacher',
            'email' => 'jt@x.test',
            'password' => 'secret123',
            'employee_no' => 'JT-01',
            'role' => 'head_teacher',
        ])->assertSessionHas('status');

        $jtUser = User::where('email', 'jt@x.test')->firstOrFail();
        $this->assertTrue($jtUser->hasRole('teacher'));
        $this->assertFalse($jtUser->hasRole('head_teacher'));

        $jtTeacher = Teacher::where('user_id', $jtUser->id)->firstOrFail();
        $this->actingAs($hmUser)->post(route('teachers.role', $jtTeacher->uid), ['role' => 'head_teacher'])->assertForbidden();
        $this->actingAs($principal)->post(route('teachers.role', $jtTeacher->uid), ['role' => 'head_teacher'])->assertSessionHas('status');
        $this->assertTrue($jtUser->fresh()->hasRole('head_teacher'));
    }

    public function test_accountant_collection_and_class_attendance_appear_on_principal_dashboard(): void
    {
        $y = AcademicYear::create(['name' => '2026', 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'is_current' => true]);
        $sec = Section::firstOrCreate(['school_class_id' => SchoolClass::where('name', 'Class 10')->value('id'), 'name' => 'A']);

        $reg = new PersonRegistry();
        $s1 = $reg->admitStudent(['name' => 'Student One'], ['academic_year_id' => $y->id, 'section_id' => $sec->id, 'roll_no' => 1]);
        $s2 = $reg->admitStudent(['name' => 'Student Two'], ['academic_year_id' => $y->id, 'section_id' => $sec->id, 'roll_no' => 2]);

        $acc = $this->user('accountant', 'acc@x.test');
        $pr = $this->user('principal', 'pr@x.test');

        $fees = new FeeService();
        $inv1 = $fees->createInvoice($s1->currentEnrollment(), 'Monthly Tuition', 1200, today()->addDays(5)->toDateString(), $acc->id, FeeType::MONTHLY, '2026-12');
        $fees->createInvoice($s2->currentEnrollment(), 'Monthly Tuition', 1200, today()->addDays(5)->toDateString(), $acc->id, FeeType::MONTHLY, '2026-12');

        $this->actingAs($acc)->post(route('fees.collect', $inv1), ['amount' => 700])->assertSessionHas('status');

        (new AttendanceService())->scan($s1->uid, $pr->id);

        $this->actingAs($pr)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('700.00')
            ->assertSee('1,700.00')
            ->assertSee('Class 10 - A')
            ->assertSee("Today's bill collections", false)
            ->assertSee('Class-wise attendance today');
    }
}
