<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\ClassRoutine;
use App\Models\Exam;
use App\Models\SchoolClass;
use App\Models\SchoolHoliday;
use App\Models\Section;
use App\Models\Subject;
use App\Models\User;
use App\Services\Attendance\HolidayCalendar;
use App\Services\Domain\PersonRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RoutineAndHolidayTest extends TestCase
{
    use RefreshDatabase;

    private User $principal;
    private AcademicYear $year;
    private SchoolClass $cls;
    private Section $secA;
    private Section $secB;
    private Subject $math;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['management.settings', 'students.view', 'admitcards.print', 'attendance.view'] as $perm) {
            Permission::findOrCreate($perm);
        }

        $pRole = Role::findOrCreate('principal');
        $pRole->syncPermissions(Permission::all());

        $this->principal = User::factory()->create(['is_active' => true]);
        $this->principal->assignRole('principal');

        $this->year = AcademicYear::create([
            'name' => '2026',
            'starts_on' => '2026-01-01',
            'ends_on' => '2026-12-31',
            'is_current' => true,
        ]);
        $this->cls = SchoolClass::create(['name' => 'Class 9', 'numeric_level' => 9]);
        $this->secA = Section::create(['school_class_id' => $this->cls->id, 'name' => 'A']);
        $this->secB = Section::create(['school_class_id' => $this->cls->id, 'name' => 'B']);
        $this->math = Subject::create(['name' => 'Mathematics', 'code' => '109']);
    }

    public function test_class_routine_creation_copy_day_and_teacher_conflict_guard(): void
    {
        $reg = new PersonRegistry();
        [, $teacher] = $reg->hireTeacher(
            ['name' => 'Rafiq Sir', 'email' => 'rafiq@test.local', 'password' => 'Secret123!'],
            ['employee_no' => 'T-55', 'designation' => 'Math Teacher']
        );

        // Add period in Section A on Sunday 09:00-09:45
        $this->actingAs($this->principal)->post(route('routines.class.store'), [
            'section_id' => $this->secA->id,
            'day_of_week' => 'sun',
            'period_no' => 1,
            'slot_type' => 'class',
            'start_time' => '09:00',
            'end_time' => '09:45',
            'subject_id' => $this->math->id,
            'teacher_id' => $teacher->id,
            'room_no' => '101',
        ])->assertRedirect();

        $this->assertSame(1, ClassRoutine::count());

        // Overlapping assignment of same teacher in Section B on Sunday 09:30-10:15 is blocked
        $this->actingAs($this->principal)->post(route('routines.class.store'), [
            'section_id' => $this->secB->id,
            'day_of_week' => 'sun',
            'period_no' => 2,
            'slot_type' => 'class',
            'start_time' => '09:30',
            'end_time' => '10:15',
            'subject_id' => $this->math->id,
            'teacher_id' => $teacher->id,
        ])->assertSessionHasErrors('teacher_id');

        // Copy Sunday schedule to Monday for Section A
        $this->actingAs($this->principal)->post(route('routines.class.copy_day'), [
            'section_id' => $this->secA->id,
            'from_day' => 'sun',
            'to_day' => 'mon',
        ])->assertRedirect();

        $this->assertSame(2, ClassRoutine::count());

        // Printable class routine renders cleanly
        $this->actingAs($this->principal)->get(route('routines.class.print', ['section_id' => $this->secA->id]))
            ->assertOk()
            ->assertSee('Mathematics')
            ->assertSee('Rafiq Sir');
    }

    public function test_exam_routine_renders_and_appears_on_admit_card(): void
    {
        $reg = new PersonRegistry();
        $student = $reg->admitStudent(
            ['name' => 'Nadia Akter'],
            ['academic_year_id' => $this->year->id, 'section_id' => $this->secA->id, 'roll_no' => 1]
        );

        $exam = Exam::create([
            'academic_year_id' => $this->year->id,
            'name' => 'Annual Exam 2026',
        ]);

        $this->actingAs($this->principal)->post(route('routines.exam.store'), [
            'exam_id' => $exam->id,
            'school_class_id' => $this->cls->id,
            'subject_id' => $this->math->id,
            'exam_date' => '2026-11-15',
            'start_time' => '10:00',
            'end_time' => '13:00',
            'room_no' => 'Hall 1',
            'instructions' => 'Bring calculator',
        ])->assertRedirect();

        // Printable Exam Routine works
        $this->actingAs($this->principal)->get(route('routines.exam.print', [
            'exam_id' => $exam->id,
            'school_class_id' => $this->cls->id,
        ]))->assertOk()->assertSee('Mathematics')->assertSee('Hall 1');

        // Admit Card automatically includes the Exam Routine table
        $this->actingAs($this->principal)->get(route('admit_cards.show', [$student->uid, $exam->id]))
            ->assertOk()
            ->assertSee('Nadia Akter')
            ->assertSee('2026-11-15')
            ->assertSee('Mathematics');
    }

    public function test_government_mandatory_holidays_and_vacation_ranges_sync_with_holiday_calendar(): void
    {
        // Load mandatory Govt holidays for 2026
        $this->actingAs($this->principal)->post(route('routines.holidays.govt'), [
            'cal_year' => 2026,
        ])->assertRedirect();

        $cal = new HolidayCalendar();
        $this->assertTrue($cal->isHoliday('2026-02-21'));
        $this->assertTrue($cal->isHoliday('2026-03-26'));
        $this->assertTrue($cal->isHoliday('2026-12-16'));
        $this->assertSame('government', $cal->forDate('2026-12-16')['kind']);

        // Add multi-day Eid vacation range (3 days)
        $this->actingAs($this->principal)->post(route('routines.holidays.store'), [
            'start_date' => '2026-03-20',
            'end_date' => '2026-03-22',
            'title' => 'Eid-ul-Fitr Vacation',
            'type' => 'vacation',
        ])->assertRedirect();

        $this->assertTrue($cal->isHoliday('2026-03-21'));
        $this->assertSame('Eid-ul-Fitr Vacation', $cal->forDate('2026-03-21')['title']);
        $this->assertGreaterThanOrEqual(10, SchoolHoliday::count());
    }
}
