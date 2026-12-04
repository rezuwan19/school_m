<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Exam;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Subject;
use App\Models\User;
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
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ScopedTeacherPermissionsTest extends TestCase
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

    public function test_class_teacher_can_only_take_own_class_student_attendance_never_teachers_or_other_classes_unless_delegated(): void
    {
        $y = AcademicYear::create(['name' => '2026', 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'is_current' => true]);
        $sec10 = Section::firstOrCreate(['school_class_id' => SchoolClass::where('name', 'Class 10')->value('id'), 'name' => 'A']);
        $sec9 = Section::firstOrCreate(['school_class_id' => SchoolClass::where('name', 'Class 9')->value('id'), 'name' => 'A']);

        $reg = new PersonRegistry();
        $s10 = $reg->admitStudent(['name' => 'Ten Student'], ['academic_year_id' => $y->id, 'section_id' => $sec10->id, 'roll_no' => 1]);
        $s9 = $reg->admitStudent(['name' => 'Nine Student'], ['academic_year_id' => $y->id, 'section_id' => $sec9->id, 'roll_no' => 1]);

        [$uHead, $tHead] = $reg->hireTeacher(['name' => 'Head Ten', 'email' => 'head10@x.test', 'password' => 'secret123'], ['employee_no' => 'HT-10']);
        $uHead->assignRole('teacher');
        $sec10->update(['class_teacher_id' => $tHead->id]);

        [$uOther, $tOther] = $reg->hireTeacher(['name' => 'Other Teacher', 'email' => 'other@x.test', 'password' => 'secret123'], ['employee_no' => 'OT-1']);
        $uOther->assignRole('teacher');

        $hm = $this->user('head_teacher', 'hm@x.test');

        // Own class student: succeeds
        $this->actingAs($uHead)->post(route('attendance.scan'), ['uid' => $s10->uid])->assertRedirect(route('attendance.kiosk'));
        $this->assertDatabaseHas('attendances', ['person_type' => 'student', 'person_id' => $s10->id]);

        // Other class student: blocked
        $rOtherClass = $this->actingAs($uHead)->post(route('attendance.scan'), ['uid' => $s9->uid]);
        $rOtherClass->assertRedirect(route('attendance.kiosk'));
        $this->assertFalse(session('scan')['ok']);
        $this->assertDatabaseMissing('attendances', ['person_type' => 'student', 'person_id' => $s9->id]);

        // Manual report mark on other class: 403
        $this->actingAs($uHead)->post(route('attendance.student_mark'), [
            'student_id' => $s9->id,
            'date' => today()->toDateString(),
        ])->assertForbidden();

        // Teacher scanning another teacher: ALWAYS blocked
        $this->actingAs($uHead)->post(route('attendance.scan'), ['uid' => $tOther->uid]);
        $this->assertFalse(session('scan')['ok']);
        $this->assertDatabaseMissing('attendances', ['person_type' => 'teacher', 'person_id' => $tOther->id]);

        // Headmaster grants delegation to uHead -> now uHead CAN scan s9, still CANNOT scan tOther
        $this->actingAs($hm)->post(route('teachers.attendance_scope', $tHead->uid), ['can_take_all_attendance' => 1])->assertSessionHas('status');
        $this->actingAs($uHead->fresh())->post(route('attendance.scan'), ['uid' => $s9->uid]);
        $this->assertTrue(session('scan')['ok']);
        $this->assertDatabaseHas('attendances', ['person_type' => 'student', 'person_id' => $s9->id]);

        $this->actingAs($uHead->fresh())->post(route('attendance.scan'), ['uid' => $tOther->uid]);
        $this->assertFalse(session('scan')['ok']);
        $this->assertDatabaseMissing('attendances', ['person_type' => 'teacher', 'person_id' => $tOther->id]);

        // Scanner account can scan both teachers and students
        $scanner = $this->user('attendance_scanner', 'scan@x.test');
        $this->actingAs($scanner)->post(route('attendance.scan'), ['uid' => $tOther->uid]);
        $this->assertTrue(session('scan')['ok']);
        $this->assertDatabaseHas('attendances', ['person_type' => 'teacher', 'person_id' => $tOther->id]);
    }

    public function test_subject_teacher_sees_student_details_and_attendance_readonly_and_only_imports_own_subject_results(): void
    {
        $y = AcademicYear::create(['name' => '2026', 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'is_current' => true]);
        $sec10 = Section::firstOrCreate(['school_class_id' => SchoolClass::where('name', 'Class 10')->value('id'), 'name' => 'A']);
        $sec9 = Section::firstOrCreate(['school_class_id' => SchoolClass::where('name', 'Class 9')->value('id'), 'name' => 'A']);

        $reg = new PersonRegistry();
        $s10 = $reg->admitStudent(['name' => 'Physics Kid', 'guardian_phone' => '01711112222'], ['academic_year_id' => $y->id, 'section_id' => $sec10->id, 'roll_no' => 1]);
        $s9 = $reg->admitStudent(['name' => 'Nine Kid'], ['academic_year_id' => $y->id, 'section_id' => $sec9->id, 'roll_no' => 1]);

        [$uSub, $tSub] = $reg->hireTeacher(['name' => 'Physics Sir', 'email' => 'phy@x.test', 'password' => 'secret123'], ['employee_no' => 'PHY-1']);
        $uSub->assignRole('teacher');

        $physics = Subject::where('code', '136')->firstOrFail();
        $chem = Subject::where('code', '137')->firstOrFail();

        DB::table('class_subject_teacher')->insert([
            'academic_year_id' => $y->id, 'section_id' => $sec10->id, 'subject_id' => $physics->id,
            'teacher_id' => $tSub->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        // Subject teacher sees student contact & attendance read-only, cannot edit students
        $this->actingAs($uSub)->get(route('students.show', $s10->uid))
            ->assertOk()
            ->assertSee('Contact details')
            ->assertSee('01711112222')
            ->assertSee('Attendance')
            ->assertDontSee('Enrol in a new academic year');

        $this->actingAs($uSub)->post(route('students.left', $s10->uid), ['reason' => 'x'])->assertForbidden();

        // Principal creates an exam
        $pr = $this->user('principal', 'pr@x.test');
        $this->actingAs($uSub)->post(route('results.exams.store'), ['name' => 'Unauthorized Exam'])->assertForbidden();
        $this->actingAs($pr)->post(route('results.exams.store'), ['name' => 'Half Yearly'])->assertSessionHas('status');
        $exam = Exam::where('name', 'Half Yearly')->firstOrFail();

        // Physics Sir CANNOT enter or import Chemistry (unassigned subject) or Class 9 Physics (unassigned class)
        $this->actingAs($uSub)->post(route('results.marks.save'), [
            'exam_id' => $exam->id,
            'section_id' => $sec10->id,
            'subject_id' => $chem->id,
            'marks' => [$s10->currentEnrollment()->id => ['cq' => 50]],
        ])->assertForbidden();

        $this->actingAs($uSub)->post(route('results.marks.save'), [
            'exam_id' => $exam->id,
            'section_id' => $sec9->id,
            'subject_id' => $physics->id,
            'marks' => [$s9->currentEnrollment()->id => ['cq' => 50]],
        ])->assertForbidden();

        // Physics Sir CAN import CSV for Class 10-A Physics, and cross-class UID (s9) is ignored
        $csv = UploadedFile::fake()->createWithContent('marks.csv', "uid,cq,mcq,practical,absent\n{$s10->uid},44,21,22,0\n{$s9->uid},50,25,25,0\n");
        $this->actingAs($uSub)->post(route('results.import'), [
            'exam_id' => $exam->id,
            'section_id' => $sec10->id,
            'subject_id' => $physics->id,
            'csv' => $csv,
        ])->assertSessionHas('status');

        $this->assertDatabaseHas('marks', [
            'enrollment_id' => $s10->currentEnrollment()->id,
            'exam_id' => $exam->id,
            'subject_id' => $physics->id,
            'cq' => 44,
            'mcq' => 21,
            'practical' => 22,
        ]);
        $this->assertDatabaseMissing('marks', [
            'enrollment_id' => $s9->currentEnrollment()->id,
            'exam_id' => $exam->id,
        ]);
    }
}
