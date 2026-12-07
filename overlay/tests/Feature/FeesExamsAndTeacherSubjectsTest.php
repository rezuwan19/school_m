<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\FeeInvoice;
use App\Models\FeePayment;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Subject;
use App\Models\User;
use App\Services\Domain\PersonRegistry;
use App\Services\Fees\FeeService;
use App\Services\Fees\FeeType;
use Database\Seeders\BdClassesSeeder;
use Database\Seeders\BdSecondarySubjectsSeeder;
use Database\Seeders\CoreAccessSeeder;
use Database\Seeders\GradingSeeder;
use Database\Seeders\PermissionsSeeder;
use Database\Seeders\RolesSeeder;
use Database\Seeders\SchoolSettingsSeeder;
use Database\Seeders\StudyGroupsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FeesExamsAndTeacherSubjectsTest extends TestCase
{
    use RefreshDatabase;

    private AcademicYear $y;

    protected function setUp(): void
    {
        parent::setUp();
        foreach ([RolesSeeder::class, PermissionsSeeder::class, CoreAccessSeeder::class, BdClassesSeeder::class, StudyGroupsSeeder::class, BdSecondarySubjectsSeeder::class, GradingSeeder::class, SchoolSettingsSeeder::class] as $s) {
            $this->seed($s);
        }
        $this->y = AcademicYear::create(['name' => '2026', 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'is_current' => true]);
    }

    private function user(string $role, string $email): User
    {
        $u = User::create(['name' => $role, 'email' => $email, 'password' => 'secret123', 'is_active' => true]);
        $u->assignRole($role);

        return $u;
    }

    private function sec(string $className): Section
    {
        return Section::firstOrCreate([
            'school_class_id' => SchoolClass::where('name', $className)->value('id'),
            'name' => 'A',
        ]);
    }

    public function test_fee_structure_has_school_coaching_and_session_without_exam_and_generates_both(): void
    {
        $acc = $this->user('accountant', 'acc@x.test');
        $c10 = SchoolClass::where('name', 'Class 10')->firstOrFail();

        $this->actingAs($acc)->get(route('fees.structure'))
            ->assertOk()
            ->assertSee('School / Class fee')
            ->assertSee('Coaching fee')
            ->assertSee('Session fee')
            ->assertDontSee('<th>Exam fee</th>', false);

        $this->actingAs($acc)->post(route('fees.structure.save'), [
            'year_id' => $this->y->id,
            'amounts' => [
                $c10->id => ['monthly' => '600', 'coaching' => '400', 'session' => '800'],
            ],
        ])->assertSessionHas('status');

        $stu = (new PersonRegistry())->admitStudent(['name' => 'Rahim'], ['academic_year_id' => $this->y->id, 'section_id' => $this->sec('Class 10')->id, 'roll_no' => 1]);

        $this->actingAs($acc)->post(route('fees.generate.run'), [
            'type' => 'school_coaching',
            'year_id' => $this->y->id,
            'month' => '2026-10',
            'due_date' => '2026-10-10',
        ])->assertSessionHas('status');

        $this->assertDatabaseHas('fee_invoices', ['enrollment_id' => $stu->currentEnrollment()->id, 'fee_type' => 'monthly', 'amount' => 600]);
        $this->assertDatabaseHas('fee_invoices', ['enrollment_id' => $stu->currentEnrollment()->id, 'fee_type' => 'coaching', 'amount' => 400]);

        // Coaching fee never gets a late fee even when overdue
        $coachingInv = FeeInvoice::where('fee_type', 'coaching')->firstOrFail();
        $this->assertSame(0.0, (new FeeService())->summary($coachingInv, '2026-12-01')['late_fee']);
    }

    public function test_exam_creation_charges_exam_fee_only_to_selected_classes(): void
    {
        $pr = $this->user('principal', 'pr@x.test');
        $reg = new PersonRegistry();

        $s10 = $reg->admitStudent(['name' => 'Ten Kid'], ['academic_year_id' => $this->y->id, 'section_id' => $this->sec('Class 10')->id, 'roll_no' => 1]);
        $s7 = $reg->admitStudent(['name' => 'Seven Kid'], ['academic_year_id' => $this->y->id, 'section_id' => $this->sec('Class 7')->id, 'roll_no' => 1]);

        $c10Id = SchoolClass::where('name', 'Class 10')->value('id');

        $this->actingAs($pr)->post(route('results.exams.store'), [
            'name' => 'Pre-Test 2026',
            'class_ids' => [$c10Id],
            'exam_fee' => '450',
            'fee_due_date' => '2026-11-15',
        ])->assertSessionHas('status');

        $this->assertDatabaseHas('fee_invoices', [
            'enrollment_id' => $s10->currentEnrollment()->id,
            'fee_type' => 'exam',
            'title' => 'Exam Fee - Pre-Test 2026',
            'amount' => 450,
        ]);
        $this->assertDatabaseMissing('fee_invoices', [
            'enrollment_id' => $s7->currentEnrollment()->id,
            'fee_type' => 'exam',
        ]);
    }

    public function test_combined_and_separate_fee_collection_and_receipt_printing(): void
    {
        $acc = $this->user('accountant', 'acc2@x.test');
        $reg = new PersonRegistry();
        $fees = new FeeService();

        $s1 = $reg->admitStudent(['name' => 'Combined Kid'], ['academic_year_id' => $this->y->id, 'section_id' => $this->sec('Class 10')->id, 'roll_no' => 1]);
        $e1 = $s1->currentEnrollment();
        $iSchool1 = $fees->createInvoice($e1, 'Monthly Tuition - Dec 2026', 500, '2026-12-20', $acc->id, FeeType::MONTHLY, '2026-12');
        $iSession1 = $fees->createInvoice($e1, 'Session Charge - 2026', 600, '2026-12-20', $acc->id, FeeType::SESSION, 'session-2026');
        $iCoach1 = $fees->createInvoice($e1, 'Coaching Fee - Dec 2026', 400, '2026-12-20', $acc->id, FeeType::COACHING, '2026-12');

        // Pay all 3 together -> redirects straight to combined receipt when print_now=1
        $resp = $this->actingAs($acc)->post(route('fees.collect_batch'), [
            'selected' => [$iSchool1->id, $iSession1->id, $iCoach1->id],
            'amounts' => [$iSchool1->id => '500', $iSession1->id => '600', $iCoach1->id => '400'],
            'print_now' => 1,
        ]);
        $firstPay = FeePayment::orderBy('id')->firstOrFail();
        $resp->assertRedirect(route('fees.receipt', ['payment' => $firstPay->id, 'autoprint' => 1]));

        $this->actingAs($acc)->get(route('fees.receipt', $firstPay))
            ->assertOk()
            ->assertSee('Monthly Tuition - Dec 2026')
            ->assertSee('Session Charge - 2026')
            ->assertSee('Coaching Fee - Dec 2026')
            ->assertSee('1,500.00');

        // Student 2: pay School + Session together, and Coaching separately
        $s2 = $reg->admitStudent(['name' => 'Split Kid'], ['academic_year_id' => $this->y->id, 'section_id' => $this->sec('Class 10')->id, 'roll_no' => 2]);
        $e2 = $s2->currentEnrollment();
        $iSchool2 = $fees->createInvoice($e2, 'School Dec', 500, '2026-12-20', $acc->id, FeeType::MONTHLY, '2026-12');
        $iSession2 = $fees->createInvoice($e2, 'Session 2026', 600, '2026-12-20', $acc->id, FeeType::SESSION, 'session-2026');
        $iCoach2 = $fees->createInvoice($e2, 'Coaching Dec', 400, '2026-12-20', $acc->id, FeeType::COACHING, '2026-12');

        $this->actingAs($acc)->post(route('fees.collect_batch'), [
            'selected' => [$iSchool2->id, $iSession2->id],
            'amounts' => [$iSchool2->id => '500', $iSession2->id => '600'],
        ])->assertSessionHas('status');

        $schoolReceipt = FeePayment::where('fee_invoice_id', $iSchool2->id)->firstOrFail();
        $this->actingAs($acc)->get(route('fees.receipt', $schoolReceipt))
            ->assertOk()
            ->assertSee('School Dec')
            ->assertSee('Session 2026')
            ->assertDontSee('Coaching Dec')
            ->assertSee('1,100.00');

        // Coaching due slip before paying coaching
        $this->actingAs($acc)->get(route('fees.slip', ['student' => $s2->uid, 'invoices' => [$iCoach2->id]]))
            ->assertOk()
            ->assertSee('Coaching Dec')
            ->assertDontSee('School Dec')
            ->assertSee('400.00');

        // Now pay Coaching separately
        $this->actingAs($acc)->post(route('fees.collect_batch'), [
            'selected' => [$iCoach2->id],
            'amounts' => [$iCoach2->id => '400'],
        ])->assertSessionHas('status');

        $coachReceipt = FeePayment::where('fee_invoice_id', $iCoach2->id)->firstOrFail();
        $this->actingAs($acc)->get(route('fees.receipt', $coachReceipt))
            ->assertOk()
            ->assertSee('Coaching Dec')
            ->assertDontSee('School Dec')
            ->assertSee('400.00');
    }

    public function test_teacher_can_be_assigned_multiple_classes_and_different_subjects_with_papers(): void
    {
        $pr = $this->user('principal', 'pr2@x.test');
        [, $teacher] = (new PersonRegistry())->hireTeacher(
            ['name' => 'Multi Subject Teacher', 'email' => 'multi@x.test', 'password' => 'secret123'],
            ['employee_no' => 'MST-01']
        );

        $sec6 = $this->sec('Class 6');
        $sec7 = $this->sec('Class 7');
        $sec8 = $this->sec('Class 8');
        $sec9 = $this->sec('Class 9');
        $sec10 = $this->sec('Class 10');

        $ban1 = Subject::where('code', '101')->firstOrFail();
        $ban2 = Subject::where('code', '102')->firstOrFail();
        $eng1 = Subject::where('code', '107')->firstOrFail();
        $eng2 = Subject::where('code', '108')->firstOrFail();

        // Assign Class 6,7,8 Bangla I & II + Class 9,10 English I & II in ONE submission
        $this->actingAs($pr)->post(route('teachers.assign', $teacher->uid), [
            'groups' => [
                [
                    'section_ids' => [$sec6->id, $sec7->id, $sec8->id],
                    'subject_ids' => [$ban1->id, $ban2->id],
                ],
                [
                    'section_ids' => [$sec9->id, $sec10->id],
                    'subject_ids' => [$eng1->id, $eng2->id],
                ],
            ],
        ])->assertSessionHas('status');

        $this->assertSame(10, DB::table('class_subject_teacher')->where('teacher_id', $teacher->id)->count());

        $this->actingAs($pr)->get(route('teachers.show', $teacher->uid))
            ->assertOk()
            ->assertSee('Class 6 - A')
            ->assertSee('Class 7 - A')
            ->assertSee('Class 8 - A')
            ->assertSee('Class 9 - A')
            ->assertSee('Class 10 - A')
            ->assertSee('BANGLA - I')
            ->assertSee('ENGLISH - II')
            ->assertSee('1st Paper')
            ->assertSee('2nd Paper');

        // Remove one assignment
        $oneId = DB::table('class_subject_teacher')->where('teacher_id', $teacher->id)->value('id');
        $this->actingAs($pr)->delete(route('teachers.assign.remove', [$teacher->uid, $oneId]))->assertSessionHas('status');
        $this->assertSame(9, DB::table('class_subject_teacher')->where('teacher_id', $teacher->id)->count());

        // Create a new subject with both 1st Paper and 2nd Paper
        $this->actingAs($pr)->post(route('teachers.subjects.store'), [
            'name' => 'Arabic',
            'code' => '131',
            'paper_mode' => 'both',
        ])->assertSessionHas('status');

        $this->assertDatabaseHas('subjects', ['name' => 'Arabic - I', 'code' => '131-1', 'pair_key' => 'ARABIC']);
        $this->assertDatabaseHas('subjects', ['name' => 'Arabic - II', 'code' => '131-2', 'pair_key' => 'ARABIC']);
    }
}
