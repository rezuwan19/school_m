<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\User;
use App\Services\Attendance\AttendanceService;
use App\Services\Domain\PersonRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class BulkIdCardAndDashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $principal;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['students.view', 'teachers.manage', 'attendance.view', 'attendance.scan'] as $perm) {
            Permission::findOrCreate($perm);
        }
        $role = Role::findOrCreate('principal');
        $role->syncPermissions(Permission::all());

        $this->principal = User::factory()->create(['is_active' => true]);
        $this->principal->assignRole('principal');
    }

    public function test_bulk_teacher_and_student_id_cards_support_page_size_and_cards_per_page(): void
    {
        $year = AcademicYear::create([
            'name' => '2026',
            'starts_on' => '2026-01-01',
            'ends_on' => '2026-12-31',
            'is_current' => true,
        ]);
        $cls = SchoolClass::create(['name' => 'Class 8', 'numeric_level' => 8]);
        $sec = Section::create(['school_class_id' => $cls->id, 'name' => 'A']);

        $reg = new PersonRegistry();
        for ($i = 1; $i <= 3; $i++) {
            $reg->hireTeacher(
                ['name' => "Teacher {$i}", 'email' => "t{$i}@school.test", 'password' => 'Secret123!'],
                ['employee_no' => "EMP-0{$i}", 'designation' => 'Assistant Teacher']
            );
            $reg->admitStudent(
                ['name' => "Student {$i}"],
                ['academic_year_id' => $year->id, 'section_id' => $sec->id, 'roll_no' => $i]
            );
        }

        // Bulk Teacher ID Cards on A4 with 9 cards/page
        $this->actingAs($this->principal)->get(route('idcards.teachers.bulk', [
            'page_size' => 'A4',
            'per_page' => 9,
        ]))
            ->assertOk()
            ->assertSee('3 card(s) (1 A4 page(s))')
            ->assertSee('Teacher 1')
            ->assertSee('Teacher 3');

        // Bulk Student ID Cards on Letter with 8 cards/page
        $this->actingAs($this->principal)->get(route('idcards.students.bulk', [
            'page_size' => 'Letter',
            'per_page' => 8,
        ]))
            ->assertOk()
            ->assertSee('3 card(s) (1 Letter page(s))')
            ->assertSee('Student 1')
            ->assertSee('Student 3');
    }

    public function test_dashboard_shows_teacher_attendance_summary_present_and_absent(): void
    {
        $reg = new PersonRegistry();
        [, $tPresent] = $reg->hireTeacher(
            ['name' => 'Present Teacher', 'email' => 'tp@school.test', 'password' => 'Secret123!'],
            ['employee_no' => 'T-100']
        );
        [, $tAbsent] = $reg->hireTeacher(
            ['name' => 'Absent Teacher', 'email' => 'ta@school.test', 'password' => 'Secret123!'],
            ['employee_no' => 'T-101']
        );

        app(AttendanceService::class)->scan($tPresent->uid, $this->principal->id);

        $html = $this->actingAs($this->principal)->get(route('dashboard'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Teacher &amp; Staff Attendance Today', $html);
        $this->assertStringContainsString('Present today: 1/2', $html);
        $this->assertStringContainsString('Present Teacher', $html);
        $this->assertStringContainsString('Absent Teacher', $html);
    }
}
