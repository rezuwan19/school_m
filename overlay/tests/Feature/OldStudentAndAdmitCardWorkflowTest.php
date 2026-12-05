<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Exam;
use App\Models\FeeInvoice;
use App\Models\OpeningDueRequest;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\User;
use App\Services\Domain\PersonRegistry;
use App\Services\Fees\FeeService;
use App\Services\Fees\FeeType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class OldStudentAndAdmitCardWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $accountant;
    private User $headSir;
    private AcademicYear $year;
    private SchoolClass $cls;
    private Section $sec;

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            'students.view', 'students.create', 'students.update',
            'fees.invoice', 'fees.collect', 'fees.waive', 'admitcards.print',
        ] as $perm) {
            Permission::findOrCreate($perm);
        }

        $accRole = Role::findOrCreate('accountant');
        $accRole->syncPermissions(['students.view', 'students.create', 'fees.collect', 'fees.invoice']);

        $headRole = Role::findOrCreate('head_teacher');
        $headRole->syncPermissions(Permission::all());

        $this->accountant = User::factory()->create(['is_active' => true]);
        $this->accountant->assignRole('accountant');

        $this->headSir = User::factory()->create(['is_active' => true]);
        $this->headSir->assignRole('head_teacher');

        $this->year = AcademicYear::create([
            'name' => '2026',
            'starts_on' => '2026-01-01',
            'ends_on' => '2026-12-31',
            'is_current' => true,
        ]);
        $this->cls = SchoolClass::create(['name' => 'Class 7', 'numeric_level' => 7]);
        $this->sec = Section::create(['school_class_id' => $this->cls->id, 'name' => 'A']);

        app(FeeService::class)->saveStructure($this->year->id, [
            $this->cls->id => [
                FeeType::MONTHLY => '1000',
                FeeType::SESSION => '2500',
                FeeType::ADMISSION => '1500',
            ],
        ]);
    }

    public function test_old_student_skips_session_fee_and_opening_due_follows_accountant_to_head_sir_workflow(): void
    {
        $this->actingAs($this->accountant)->post(route('students.store'), [
            'name' => 'Old Student Karim',
            'academic_year_id' => $this->year->id,
            'section_id' => $this->sec->id,
            'roll_no' => 1,
            'student_type' => 'old',
            'session_fee_status' => 'paid_before_live',
            'opening_due_months' => 2,
            'opening_due_amount' => 2000,
            'opening_due_note' => '2 months due before Jan 1',
            'charge_fees' => '1',
        ])->assertRedirect();

        $oldStudent = Student::where('name', 'Old Student Karim')->firstOrFail();
        $this->assertTrue($oldStudent->isOldStudent());
        $this->assertSame('paid_before_live', $oldStudent->session_fee_status);

        // Session & Admission fees were NOT created for the old student
        $enr = $oldStudent->currentEnrollment();
        $this->assertSame(0, FeeInvoice::where('enrollment_id', $enr->id)->count());

        // Bulk session fee generation also skips old students
        $res = app(FeeService::class)->generateSession($this->year->id, '2026-01-15', $this->cls->id);
        $this->assertSame(0, $res['created']);
        $this->assertSame(1, $res['skipped']);

        // Monthly tuition applies to old students as well
        $mRes = app(FeeService::class)->generateMonthly($this->year->id, '2026-01', '2026-01-10', $this->cls->id);
        $this->assertSame(1, $mRes['created']);

        // Opening due starts at pending_accountant
        $req = OpeningDueRequest::where('student_id', $oldStudent->id)->firstOrFail();
        $this->assertSame('pending_accountant', $req->status);

        // Accountant verifies and submits to Head Sir
        $this->actingAs($this->accountant)->post(route('fees.approvals.opening_due.accountant', $req->id), [
            'accountant_verified_amount' => 2500,
            'due_months' => 2,
            'accountant_note' => 'Verified with old register',
        ])->assertRedirect();
        $this->assertSame('pending_head', $req->fresh()->status);

        // Head Sir requests changes -> goes back to Accountant
        $this->actingAs($this->headSir)->post(route('fees.approvals.opening_due.head', $req->id), [
            'decision' => 'request_changes',
            'head_remarks' => 'Should be 2000, not 2500',
        ])->assertRedirect();
        $this->assertSame('changes_requested', $req->fresh()->status);

        // Accountant resubmits -> Head Sir approves -> FeeInvoice created
        $this->actingAs($this->accountant)->post(route('fees.approvals.opening_due.accountant', $req->id), [
            'accountant_verified_amount' => 2000,
            'due_months' => 2,
        ])->assertRedirect();

        $this->actingAs($this->headSir)->post(route('fees.approvals.opening_due.head', $req->id), [
            'decision' => 'approve',
            'head_remarks' => 'Approved',
        ])->assertRedirect();

        $req->refresh();
        $this->assertSame('approved', $req->status);
        $this->assertNotNull($req->fee_invoice_id);
        $this->assertSame(2000.0, (float) $req->feeInvoice->amount);
    }

    public function test_admit_card_is_locked_with_dues_and_unlocked_when_paid_or_approved_by_headmaster(): void
    {
        $reg = new PersonRegistry();
        $s1 = $reg->admitStudent(
            ['name' => 'Paid Student'],
            ['academic_year_id' => $this->year->id, 'section_id' => $this->sec->id, 'roll_no' => 10]
        );
        $s2 = $reg->admitStudent(
            ['name' => 'Due Student'],
            ['academic_year_id' => $this->year->id, 'section_id' => $this->sec->id, 'roll_no' => 11]
        );

        $exam = Exam::create([
            'academic_year_id' => $this->year->id,
            'name' => 'Half Yearly 2026',
            'exam_fee' => 500,
            'fee_due_date' => '2026-06-10',
        ]);

        $fees = app(FeeService::class);
        $fees->chargeExamForClasses($exam, [$this->cls->id], 500, '2026-06-10', $this->accountant->id);

        // Pay s1's exam fee completely
        $inv1 = FeeInvoice::where('enrollment_id', $s1->currentEnrollment()->id)->firstOrFail();
        $fees->collect($inv1, 500, $this->accountant->id);

        // s1 can view & print admit card
        $this->actingAs($this->accountant)->get(route('admit_cards.show', [$s1->uid, $exam->id]))
            ->assertOk()
            ->assertSee('Paid Student')
            ->assertSee('Dues Cleared');

        // s2 has unpaid dues -> admit card is blocked (403)
        $this->actingAs($this->accountant)->get(route('admit_cards.show', [$s2->uid, $exam->id]))
            ->assertForbidden();

        // Accountant requests override from Headmaster/Principal
        $this->actingAs($this->accountant)->post(route('fees.approvals.admit_override.request'), [
            'student_id' => $s2->id,
            'exam_id' => $exam->id,
            'request_reason' => 'Guardian spoke with Principal, will pay after exam',
        ])->assertRedirect();

        $override = $s2->admitCardOverrides()->firstOrFail();
        $this->assertSame('pending', $override->status);

        // Still blocked while pending
        $this->actingAs($this->accountant)->get(route('admit_cards.show', [$s2->uid, $exam->id]))
            ->assertForbidden();

        // Head Sir approves override -> s2 can now view & print admit card despite dues
        $this->actingAs($this->headSir)->post(route('fees.approvals.admit_override.review', $override->id), [
            'decision' => 'approved',
            'review_remarks' => 'Allowed to sit in exam',
        ])->assertRedirect();

        $this->actingAs($this->accountant)->get(route('admit_cards.show', [$s2->uid, $exam->id]))
            ->assertOk()
            ->assertSee('Due Student')
            ->assertSee('Approved (Special Permission)');
    }
}
