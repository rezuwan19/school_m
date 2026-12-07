<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Section;
use App\Models\SchoolClass;
use App\Models\Student;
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
use Database\Seeders\StudyGroupsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** HTTP স্তর: লগইন, রোল-ভিত্তিক অ্যাক্সেস, স্ক্যান, টাকা গ্রহণ, আপডেট পাতার সুরক্ষা (Laravel + Spatie সহ) */
class HttpAccessTest extends TestCase
{
    use RefreshDatabase;

    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();
        foreach ([RolesSeeder::class, PermissionsSeeder::class, CoreAccessSeeder::class, BdClassesSeeder::class, StudyGroupsSeeder::class, BdSecondarySubjectsSeeder::class, GradingSeeder::class] as $s) {
            $this->seed($s);
        }
        $y = AcademicYear::create(['name' => '2026', 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'is_current' => true]);
        $sec = Section::firstOrCreate(['school_class_id' => SchoolClass::where('name', 'Class 10')->value('id'), 'name' => 'A']);
        $this->student = (new PersonRegistry())->admitStudent(['name' => 'Rahim'], ['academic_year_id' => $y->id, 'section_id' => $sec->id, 'roll_no' => 1]);
    }

    private function staff(string $role, string $email): User
    {
        $u = User::create(['name' => $role, 'email' => $email, 'password' => 'secret123', 'is_active' => true]);
        $u->assignRole($role);

        return $u;
    }

    public function test_guest_is_sent_to_login(): void
    {
        $this->get('/')->assertRedirect(route('login'));
        $this->get('/scan')->assertRedirect(route('login'));
    }

    public function test_login_and_disabled_account(): void
    {
        $u = $this->staff('accountant', 'a@x.test');
        $this->post('/login', ['email' => 'a@x.test', 'password' => 'secret123'])->assertRedirect(route('dashboard'));
        $this->post('/logout');
        $u->update(['is_active' => false]);
        $this->post('/login', ['email' => 'a@x.test', 'password' => 'secret123'])->assertSessionHasErrors('email');
    }

    public function test_update_page_is_super_admin_only(): void
    {
        $this->actingAs($this->staff('accountant', 'a@x.test'))->get('/update')->assertForbidden();
        $this->actingAs($this->staff('principal', 'p@x.test'))->get('/update')->assertForbidden();
        $this->actingAs($this->staff('super_admin', 's@x.test'))->get('/update')->assertOk();
    }

    public function test_invalid_scan_is_rejected_and_valid_scan_redirects(): void
    {
        $this->actingAs($this->staff('accountant', 'a@x.test'));
        $this->post('/scan', ['uid' => 'S0000001'])->assertSessionHasErrors('uid');         // ভুল চেক ডিজিট
        $this->post('/scan', ['uid' => strtolower($this->student->uid)])->assertRedirect(route('scan.show', $this->student->uid));
    }

    public function test_accountant_can_collect_cash_but_does_not_see_results(): void
    {
        $acc = $this->staff('accountant', 'a@x.test');
        $inv = (new FeeService())->createInvoice($this->student->currentEnrollment(), 'Tuition', 500, today()->addDays(5)->toDateString(), $acc->id);

        $this->actingAs($acc)->get(route('scan.show', $this->student->uid))
            ->assertOk()->assertSee('Take payment')->assertDontSee('Results (previous and current)');
        $this->actingAs($acc)->post(route('fees.collect', $inv), ['amount' => 200])->assertSessionHas('status');
        $this->assertDatabaseHas('fee_payments', ['fee_invoice_id' => $inv->id, 'received_by' => $acc->id]);
        $this->actingAs($acc)->post(route('fees.collect', $inv), ['amount' => 9999])->assertSessionHasErrors('collect');
    }

    public function test_class_head_sees_results_but_no_collection_and_unrelated_teacher_sees_little(): void
    {
        $reg = new PersonRegistry();
        [$u1, $head] = $reg->hireTeacher(['name' => 'Head', 'email' => 'h@x.test', 'password' => 'secret123'], ['employee_no' => 'E1']);
        $u1->assignRole('teacher');
        [$u2] = $reg->hireTeacher(['name' => 'Other', 'email' => 'o@x.test', 'password' => 'secret123'], ['employee_no' => 'E2']);
        $u2->assignRole('teacher');
        $this->student->currentEnrollment()->section->update(['class_teacher_id' => $head->id]);

        $this->actingAs($u1)->get(route('scan.show', $this->student->uid))
            ->assertOk()->assertSee('Results (previous and current)')->assertDontSee('Take payment');
        $this->actingAs($u2)->get(route('scan.show', $this->student->uid))
            ->assertOk()->assertSee($this->student->uid)->assertDontSee('Results (previous and current)')->assertDontSee('Contact details');
    }

    public function test_student_role_cannot_use_scan(): void
    {
        $this->actingAs($this->staff('student', 'st@x.test'))->get('/scan')->assertForbidden();
    }

    public function test_unselected_teacher_cannot_use_attendance_scanner_while_scanner_account_can(): void
    {
        [$u, $teacher] = (new PersonRegistry())->hireTeacher(['name' => 'Head', 'email' => 't@x.test', 'password' => 'secret123'], ['employee_no' => 'T-HTTP-1']);
        $u->assignRole('teacher');
        $this->student->currentEnrollment()->section->update(['class_teacher_id' => $teacher->id]);

        $this->actingAs($u)->post('/attendance/scan', ['uid' => $this->student->uid])->assertForbidden();

        $scanner = $this->staff('attendance_scanner', 'gate@x.test');
        $this->actingAs($scanner)->post('/attendance/scan', ['uid' => $this->student->uid])->assertRedirect(route('attendance.kiosk'))->assertSessionHas('scan');
        $this->assertDatabaseHas('attendances', ['person_type' => 'student', 'person_id' => $this->student->id]);
    }

    public function test_principal_can_waive_but_accountant_cannot(): void
    {
        $inv = (new FeeService())->createInvoice($this->student->currentEnrollment(), 'Tuition', 500, today()->addDays(5)->toDateString());
        $this->actingAs($this->staff('accountant', 'a@x.test'))->post(route('fees.waive', $inv), ['amount' => 50, 'reason' => 'x'])->assertForbidden();
        $this->actingAs($this->staff('principal', 'p@x.test'))->post(route('fees.waive', $inv), ['amount' => 50, 'reason' => 'Poor family'])->assertSessionHas('status');
        $this->assertDatabaseHas('fee_waivers', ['fee_invoice_id' => $inv->id, 'amount' => 50]);
    }

    // ---------------------------------------------------------------- v0.1.2 ফি পাতা

    private function classId(string $name): int
    {
        return (int) SchoolClass::where('name', $name)->value('id');
    }

    public function test_fee_pages_need_the_invoice_permission(): void
    {
        $teacher = $this->staff('teacher', 't@x.test');
        foreach (['fees.index', 'fees.structure', 'fees.generate', 'fees.dues', 'fees.collection'] as $route) {
            $this->actingAs($teacher)->get(route($route))->assertForbidden();
        }
        foreach (['accountant', 'principal'] as $role) {
            $u = $this->staff($role, $role . '@x.test');
            foreach (['fees.index', 'fees.structure', 'fees.generate', 'fees.dues', 'fees.collection'] as $route) {
                $this->actingAs($u)->get(route($route))->assertOk();
            }
        }
    }

    public function test_accountant_sets_structure_then_previews_and_generates_monthly_invoices(): void
    {
        $acc = $this->staff('accountant', 'a@x.test');
        $year = AcademicYear::first();
        $this->actingAs($acc)->post(route('fees.structure.save'), ['year_id' => $year->id, 'amounts' => [$this->classId('Class 10') => ['monthly' => '500', 'exam' => '300']]])
            ->assertSessionHas('status');
        $this->assertDatabaseHas('fee_structures', ['school_class_id' => $this->classId('Class 10'), 'fee_type' => 'monthly', 'amount' => 500]);

        $payload = ['type' => 'monthly', 'year_id' => $year->id, 'month' => '2027-03', 'due_date' => '2027-03-10'];
        $this->actingAs($acc)->post(route('fees.generate.run'), $payload + ['preview' => 1])->assertSessionHas('status');
        $this->assertDatabaseCount('fee_invoices', 0);                          // প্রিভিউতে কিছু তৈরি হয় না

        $this->actingAs($acc)->post(route('fees.generate.run'), $payload)->assertSessionHas('status');
        $this->assertDatabaseHas('fee_invoices', ['enrollment_id' => $this->student->currentEnrollment()->id, 'fee_type' => 'monthly', 'period' => '2027-03', 'amount' => 500]);
        $this->actingAs($acc)->post(route('fees.generate.run'), $payload);      // আবার চালালে ডুপ্লিকেট নয়
        $this->assertDatabaseCount('fee_invoices', 1);
    }

    public function test_teacher_cannot_save_structure_or_generate(): void
    {
        $t = $this->staff('teacher', 't@x.test');
        $year = AcademicYear::first();
        $this->actingAs($t)->post(route('fees.structure.save'), ['year_id' => $year->id, 'amounts' => [1 => ['monthly' => '1']]])->assertForbidden();
        $this->actingAs($t)->post(route('fees.generate.run'), ['type' => 'session', 'year_id' => $year->id, 'due_date' => '2027-01-01'])->assertForbidden();
        $this->assertDatabaseCount('fee_structures', 0);
    }

    public function test_generate_validates_input(): void
    {
        $acc = $this->staff('accountant', 'a@x.test');
        $year = AcademicYear::first();
        $this->actingAs($acc)->post(route('fees.generate.run'), ['type' => 'monthly', 'year_id' => $year->id, 'due_date' => '2027-03-10'])->assertSessionHasErrors('month');
        $this->actingAs($acc)->post(route('fees.generate.run'), ['type' => 'exam', 'year_id' => $year->id, 'due_date' => '2027-03-10'])->assertSessionHasErrors('exam_name');
        $this->actingAs($acc)->post(route('fees.generate.run'), ['type' => 'bogus', 'year_id' => $year->id, 'due_date' => '2027-03-10'])->assertSessionHasErrors('type');
    }

    public function test_dues_and_collection_csv_downloads(): void
    {
        $acc = $this->staff('accountant', 'a@x.test');
        $inv = (new FeeService())->createInvoice($this->student->currentEnrollment(), 'Tuition Jan', 400, today()->addDays(30)->toDateString(), $acc->id, FeeType::MONTHLY, '2099-01');
        (new FeeService())->collect($inv, 100, $acc->id);

        $r = $this->actingAs($acc)->get(route('fees.dues', ['format' => 'csv']));
        $r->assertOk()->assertHeader('Content-Disposition', 'attachment; filename="dues-' . today()->toDateString() . '.csv"');
        $this->assertStringContainsString($this->student->uid, $r->getContent());
        $this->assertStringContainsString('300.00', $r->getContent());

        $c = $this->actingAs($acc)->get(route('fees.collection', ['format' => 'csv']));
        $c->assertOk();
        $this->assertStringContainsString('R000001', $c->getContent());
    }

    public function test_admission_form_charges_admission_and_session_fees_when_asked(): void
    {
        $pr = $this->staff('principal', 'p@x.test');
        $year = AcademicYear::first();
        $c10 = $this->classId('Class 10');
        (new FeeService())->saveStructure($year->id, [$c10 => ['admission' => '1500', 'session' => '600']]);
        $sec = Section::where('school_class_id', $c10)->first();
        $form = ['name' => 'New Kid', 'academic_year_id' => $year->id, 'section_id' => $sec->id, 'roll_no' => 9];

        $this->actingAs($pr)->post(route('students.store'), $form + ['charge_fees' => 1])->assertSessionHas('status');
        $kid = Student::where('name', 'New Kid')->firstOrFail();
        $this->assertDatabaseHas('fee_invoices', ['enrollment_id' => $kid->currentEnrollment()->id, 'fee_type' => 'admission', 'amount' => 1500]);
        $this->assertDatabaseHas('fee_invoices', ['enrollment_id' => $kid->currentEnrollment()->id, 'fee_type' => 'session', 'amount' => 600]);

        $this->actingAs($pr)->post(route('students.store'), ['name' => 'No Fee Kid', 'roll_no' => 10] + $form);   // box not ticked
        $this->assertDatabaseMissing('fee_invoices', ['enrollment_id' => Student::where('name', 'No Fee Kid')->first()->currentEnrollment()->id]);
    }

    /** রিগ্রেশন (v0.1.3): admin/principal-এর student পাতায় ভর্তি-ফর্মের $sections নাম প্রোফাইলের $sections-এ চাপা পড়ে 500 দিত। */
    public function test_admin_and_principal_can_open_a_student_page_with_the_manage_forms(): void
    {
        foreach (['super_admin', 'principal'] as $role) {
            $u = $this->staff($role, $role . '@x.test');
            $this->actingAs($u)->get(route('students.show', $this->student->uid))
                ->assertOk()->assertSee('Enrol in a new academic year')->assertSee('Class / section');
        }
        foreach (['accountant', 'teacher'] as $role) {          // ম্যানেজ-ফর্ম নেই, কিন্তু পাতা খোলে
            $u = $this->staff($role, $role . '@x.test');
            $this->actingAs($u)->get(route('students.show', $this->student->uid))->assertOk()->assertDontSee('Enrol in a new academic year');
        }
    }
}
