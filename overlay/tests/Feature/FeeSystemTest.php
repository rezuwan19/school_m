<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\FeeInvoice;
use App\Models\FeeStructure;
use App\Models\Section;
use App\Models\SchoolClass;
use App\Models\Setting;
use App\Models\Student;
use App\Models\User;
use App\Services\Domain\PersonRegistry;
use App\Services\Fees\FeeReports;
use App\Services\Fees\FeeService;
use App\Services\Fees\FeeType;
use Database\Seeders\BdClassesSeeder;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** v0.1.2: ফির ধরন, ক্লাসভিত্তিক তালিকা, অটো ইনভয়েস, দেরির ফি (শুধু মাসিক), ভর্তির সময় চার্জ, বকেয়া ও আদায়ের রিপোর্ট */
class FeeSystemTest extends TestCase
{
    use RefreshDatabase;

    private AcademicYear $y;
    private FeeService $fees;
    private PersonRegistry $reg;
    private User $acc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(BdClassesSeeder::class);
        $this->y = AcademicYear::create(['name' => '2027', 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31', 'is_current' => true]);
        $this->fees = new FeeService();
        $this->reg = new PersonRegistry();
        $this->acc = User::create(['name' => 'Accountant', 'email' => 'acc@x.test', 'password' => 'secret']);
        Setting::put('fees.late_fee_type', 'flat');
        Setting::put('fees.late_fee_amount', '50');
    }

    private function cls(string $name): SchoolClass
    {
        return SchoolClass::where('name', $name)->firstOrFail();
    }

    private function section(string $class, string $name = 'A'): Section
    {
        return Section::firstOrCreate(['school_class_id' => $this->cls($class)->id, 'name' => $name]);
    }

    private function admit(string $name, string $class, int $roll, string $sec = 'A', ?string $admittedOn = null): Student
    {
        $data = ['name' => $name, 'guardian_phone' => '01700000000'];
        if ($admittedOn) {
            $data['admitted_on'] = $admittedOn;
        }

        return $this->reg->admitStudent($data, ['academic_year_id' => $this->y->id, 'section_id' => $this->section($class, $sec)->id, 'roll_no' => $roll]);
    }

    private function structure(array $perClass): void
    {
        $input = [];
        foreach ($perClass as $class => $types) {
            $input[$this->cls($class)->id] = $types;
        }
        $this->fees->saveStructure($this->y->id, $input);
    }

    // ---------------------------------------------------------------- KG ও ফির তালিকা

    public function test_kg_class_exists_with_level_zero_and_a_default_section(): void
    {
        $kg = $this->cls('KG');
        $this->assertSame(0, (int) $kg->numeric_level);
        $this->assertTrue(Section::where('school_class_id', $kg->id)->where('name', 'A')->exists());
        $this->assertSame(11, SchoolClass::count());                 // KG + Class 1..10
    }

    public function test_structure_save_update_and_blank_removes_a_fee(): void
    {
        $kg = $this->cls('KG')->id;
        $c10 = $this->cls('Class 10')->id;
        $n = $this->fees->saveStructure($this->y->id, [
            $kg => ['monthly' => '300', 'admission' => '1000', 'exam' => '', 'session' => '0'],
            $c10 => ['monthly' => '500.50', 'exam' => '350'],
        ]);
        $this->assertSame(6, $n);                                  // প্রক্রিয়া হওয়া ঘর: KG ৪টি + Class 10 ২টি
        $this->assertSame(300.0, $this->fees->structureAmount($this->y->id, $kg, 'monthly'));
        $this->assertSame(1000.0, $this->fees->structureAmount($this->y->id, $kg, 'admission'));
        $this->assertSame(0.0, $this->fees->structureAmount($this->y->id, $kg, 'exam'));
        $this->assertSame(500.5, $this->fees->structureAmount($this->y->id, $c10, 'monthly'));
        $this->assertSame(4, FeeStructure::count());              // বাকি ঘর: KG monthly+admission, Class 10 monthly+exam (খালি ও 0 মোছা/বাদ)
    }

    public function test_structure_rejects_bad_amounts_and_changes_nothing(): void
    {
        $kg = $this->cls('KG')->id;
        $this->fees->saveStructure($this->y->id, [$kg => ['monthly' => '300']]);
        try {
            $this->fees->saveStructure($this->y->id, [$kg => ['monthly' => '400', 'exam' => 'abc']]);
            $this->fail('non-numeric amount must fail');
        } catch (DomainException $e) {
            $this->assertStringContainsString('number', $e->getMessage());
        }
        $this->assertSame(300.0, $this->fees->structureAmount($this->y->id, $kg, 'monthly'));   // রোলব্যাক
        try {
            $this->fees->saveStructure($this->y->id, [$kg => ['monthly' => '-5']]);
            $this->fail('negative amount must fail');
        } catch (DomainException $e) {
            $this->assertTrue(true);
        }
    }

    // ---------------------------------------------------------------- মাসিক বেতন অটো

    public function test_generate_monthly_uses_each_classes_amount_and_is_idempotent(): void
    {
        $this->structure(['KG' => ['monthly' => '300'], 'Class 10' => ['monthly' => '500']]);
        $a = $this->admit('KG kid', 'KG', 1);
        $b = $this->admit('Ten one', 'Class 10', 1);
        $c = $this->admit('Class five', 'Class 5', 1);                 // তালিকায় মাসিক নেই

        $r = $this->fees->generateMonthly($this->y->id, '2027-03', '2027-03-10', null, null, $this->acc->id);
        $this->assertSame(['created' => 2, 'skipped' => 0, 'no_fee' => 1, 'amount' => 800.0], $r);

        $ia = $a->currentEnrollment()->invoices()->first();
        $ib = $b->currentEnrollment()->invoices()->first();
        $this->assertSame(300.0, (float) $ia->amount);
        $this->assertSame(500.0, (float) $ib->amount);
        $this->assertSame('Monthly Tuition - Mar 2027', $ia->title);
        $this->assertSame('monthly', $ia->fee_type);
        $this->assertSame('2027-03', $ia->period);
        $this->assertSame('2027-03-10', $ia->due_date->toDateString());
        $this->assertCount(0, $c->currentEnrollment()->invoices);

        // আবার চালালে ডুপ্লিকেট নয়
        $r2 = $this->fees->generateMonthly($this->y->id, '2027-03', '2027-03-10');
        $this->assertSame(['created' => 0, 'skipped' => 2, 'no_fee' => 1, 'amount' => 0.0], $r2);
        $this->assertSame(2, FeeInvoice::count());

        // পরের মাস আলাদা ইনভয়েস
        $this->assertSame(2, $this->fees->generateMonthly($this->y->id, '2027-04', '2027-04-10')['created']);
        $this->assertSame(4, FeeInvoice::count());
    }

    public function test_generate_monthly_skips_left_students_and_can_filter_class_or_section(): void
    {
        $this->structure(['Class 6' => ['monthly' => '400'], 'Class 7' => ['monthly' => '450']]);
        $a = $this->admit('A', 'Class 6', 1, 'A');
        $b = $this->admit('B', 'Class 6', 2, 'B');
        $left = $this->admit('L', 'Class 6', 3, 'A');
        $c7 = $this->admit('C7', 'Class 7', 1);
        $this->reg->markLeft($left);

        $r = $this->fees->generateMonthly($this->y->id, '2027-05', '2027-05-10', $this->cls('Class 6')->id);
        $this->assertSame(2, $r['created']);                           // a, b (left বাদ, Class 7 বাদ)
        $this->assertCount(0, $c7->currentEnrollment()->invoices);
        $this->assertCount(0, $left->currentEnrollment()->invoices);

        $r2 = $this->fees->generateMonthly($this->y->id, '2027-05', '2027-05-10', null, $this->section('Class 7')->id);
        $this->assertSame(1, $r2['created']);
        $this->assertSame(0, $r2['skipped']);
    }

    public function test_generate_monthly_rejects_a_bad_month(): void
    {
        foreach (['2027-13', '2027-3', 'March', '', '2027-00'] as $bad) {
            try {
                $this->fees->generateMonthly($this->y->id, $bad, '2027-03-10');
                $this->fail("month '$bad' must fail");
            } catch (DomainException $e) {
                $this->assertStringContainsString('Month', $e->getMessage());
            }
        }
    }

    // ---------------------------------------------------------------- পরীক্ষা, সেশন, ভর্তি

    public function test_exam_and_session_generation_and_case_insensitive_exam_name(): void
    {
        $this->structure(['Class 8' => ['exam' => '300', 'session' => '800']]);
        $s = $this->admit('Eight', 'Class 8', 1);

        $this->assertSame(1, $this->fees->generateExam($this->y->id, '  Half   Yearly ', '2027-06-20')['created']);
        $inv = $s->currentEnrollment()->invoices()->first();
        $this->assertSame('Exam Fee - Half Yearly', $inv->title);
        $this->assertSame('exam', $inv->fee_type);
        $this->assertSame(1, $this->fees->generateExam($this->y->id, 'half yearly', '2027-06-20')['skipped']);   // বড়/ছোট হাতের অক্ষর একই
        $this->assertSame(1, $this->fees->generateExam($this->y->id, 'Annual', '2027-11-20')['created']);
        try {
            $this->fees->generateExam($this->y->id, '   ', '2027-06-20');
            $this->fail('empty exam name must fail');
        } catch (DomainException $e) {
            $this->assertStringContainsString('Exam name', $e->getMessage());
        }

        $this->assertSame(1, $this->fees->generateSession($this->y->id, '2027-01-31')['created']);
        $this->assertSame(1, $this->fees->generateSession($this->y->id, '2027-01-31')['skipped']);
        $this->assertSame('Session Charge - 2027', $s->currentEnrollment()->invoices()->where('fee_type', 'session')->value('title'));
    }

    public function test_admission_creates_admission_and_session_invoices_due_after_the_configured_days(): void
    {
        $this->structure(['Class 3' => ['admission' => '1500', 'session' => '600', 'monthly' => '350']]);
        Setting::put('fees.admission_due_days', '10');
        $s = $this->admit('New kid', 'Class 3', 1, 'A', '2027-02-01');
        $made = $this->fees->chargeOnAdmission($s->currentEnrollment(), $this->acc->id);
        $this->assertCount(2, $made);
        $by = collect($made)->keyBy('fee_type');
        $this->assertSame(1500.0, (float) $by['admission']->amount);
        $this->assertSame(600.0, (float) $by['session']->amount);
        $this->assertSame('2027-02-11', $by['admission']->due_date->toDateString());
        $this->assertSame([], $this->fees->chargeOnAdmission($s->currentEnrollment()));      // দ্বিতীয়বার নয়
        $this->assertSame(2, FeeInvoice::count());
    }

    public function test_admission_without_structure_creates_nothing(): void
    {
        $s = $this->admit('No fees configured', 'Class 4', 1);
        $this->assertSame([], $this->fees->chargeOnAdmission($s->currentEnrollment()));
        $this->assertSame(0, FeeInvoice::count());
    }

    // ---------------------------------------------------------------- দেরির ফি শুধু মাসিক

    public function test_late_fee_applies_only_to_monthly_invoices(): void
    {
        $this->structure(['Class 9' => ['monthly' => '500', 'admission' => '1000', 'exam' => '300', 'session' => '700']]);
        $e = $this->admit('Nine', 'Class 9', 1)->currentEnrollment();
        $due = '2027-02-10';
        $monthly = $this->fees->createInvoice($e, 'Tuition', 500, $due, null, FeeType::MONTHLY, '2027-02');
        $adm = $this->fees->createInvoice($e, 'Admission', 1000, $due, null, FeeType::ADMISSION, 'admission');
        $exam = $this->fees->createInvoice($e, 'Exam', 300, $due, null, FeeType::EXAM, 'x');
        $ses = $this->fees->createInvoice($e, 'Session', 700, $due, null, FeeType::SESSION, 's');
        $other = $this->fees->createInvoice($e, 'Misc', 100, $due);

        $asOf = '2027-03-01';
        $this->assertSame(550.0, $this->fees->summary($monthly, $asOf)['due']);       // +50 দেরির ফি
        foreach ([[$adm, 1000.0], [$exam, 300.0], [$ses, 700.0], [$other, 100.0]] as [$inv, $amt]) {
            $s = $this->fees->summary($inv, $asOf);
            $this->assertSame($amt, $s['due'], $inv->fee_type);
            $this->assertSame(0.0, $s['late_fee'], $inv->fee_type);
            $this->assertTrue($s['overdue']);                                          // বকেয়া হিসেবে overdue, কিন্তু ফি নেই
        }
        // প্রদানের সময় জমা হয়: পরীক্ষার ফিতে late_fee_charged ০ থাকে
        $this->fees->collect($exam, 300, $this->acc->id);
        $this->assertSame(0.0, (float) $exam->fresh()->late_fee_charged);
    }

    public function test_per_day_late_fee_with_cap_on_monthly(): void
    {
        Setting::put('fees.late_fee_type', 'per_day');
        Setting::put('fees.late_fee_amount', '10');
        Setting::put('fees.late_fee_cap', '100');
        Setting::put('fees.late_grace_days', '2');
        $e = $this->admit('P', 'Class 2', 1)->currentEnrollment();
        $inv = $this->fees->createInvoice($e, 'T', 400, '2027-04-10', null, FeeType::MONTHLY, '2027-04');
        $this->assertSame(0.0, $this->fees->summary($inv, '2027-04-12')['late_fee']);     // ছাড়ের ২ দিনের মধ্যে
        $this->assertSame(30.0, $this->fees->summary($inv, '2027-04-15')['late_fee']);    // (৫-২)×১০
        $this->assertSame(100.0, $this->fees->summary($inv, '2027-06-01')['late_fee']);   // ক্যাপ
    }

    // ---------------------------------------------------------------- ডুপ্লিকেট ও ডাটাবেস সুরক্ষা

    public function test_duplicate_period_is_blocked_by_service_and_by_database(): void
    {
        $e = $this->admit('D', 'Class 1', 1)->currentEnrollment();
        $this->fees->createInvoice($e, 'T', 100, '2027-01-10', null, FeeType::MONTHLY, '2027-01');
        try {
            $this->fees->createInvoice($e, 'T again', 100, '2027-01-10', null, FeeType::MONTHLY, '2027-01');
            $this->fail('duplicate must fail');
        } catch (DomainException $ex) {
            $this->assertStringContainsString('already exists', $ex->getMessage());
        }
        // সার্ভিস এড়িয়ে সরাসরি ঢোকালেও ডাটাবেসের ইউনিক ইনডেক্স আটকায়
        $this->expectException(QueryException::class);
        DB::table('fee_invoices')->insert([
            'enrollment_id' => $e->id, 'fee_type' => 'monthly', 'period' => '2027-01', 'title' => 'raw', 'amount' => 1,
            'due_date' => '2027-01-10', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_custom_invoices_without_period_can_repeat_and_unknown_type_is_rejected(): void
    {
        $e = $this->admit('C', 'Class 1', 1)->currentEnrollment();
        $this->fees->createInvoice($e, 'Picnic', 200, '2027-01-10');
        $this->fees->createInvoice($e, 'Picnic', 200, '2027-01-10');
        $this->assertSame(2, FeeInvoice::count());
        $this->assertSame(0, FeeInvoice::where('fee_type', '!=', 'other')->count());
        $this->expectException(DomainException::class);
        $this->fees->createInvoice($e, 'X', 10, '2027-01-10', null, 'bogus');
    }

    // ---------------------------------------------------------------- রিপোর্ট: বকেয়া

    public function test_dues_report_groups_by_student_filters_and_totals(): void
    {
        $this->structure(['KG' => ['monthly' => '300', 'exam' => '100'], 'Class 10' => ['monthly' => '500', 'exam' => '300']]);
        $k1 = $this->admit('KG one', 'KG', 1);
        $t1 = $this->admit('Ten one', 'Class 10', 1);
        $t2 = $this->admit('Ten two', 'Class 10', 2);
        $gone = $this->admit('Left kid', 'Class 10', 3);
        $this->fees->generateMonthly($this->y->id, '2027-01', '2027-01-10', null, null, $this->acc->id);
        $this->fees->generateMonthly($this->y->id, '2027-02', '2027-02-10', null, null, $this->acc->id);
        $this->fees->generateExam($this->y->id, 'Half Yearly', '2027-06-20', null, null, $this->acc->id);
        $this->reg->markLeft($gone);

        // ২০২৭-০২-২০ তারিখে: জানুয়ারি+ফেব্রুয়ারি মাসিক overdue (+৫০ করে), পরীক্ষা এখনো due নয়
        $asOf = '2027-02-20';
        $rep = (new FeeReports())->dues($this->y->id, null, null, null, false, $asOf);
        $this->assertSame(3, $rep['students']);                          // left বাদ
        $this->assertSame('KG one', $rep['rows'][0]['student']->name);     // KG আগে, তারপর Class 10 রোল অনুযায়ী
        $this->assertSame(['Ten one', 'Ten two'], [$rep['rows'][1]['student']->name, $rep['rows'][2]['student']->name]);
        // KG: (300+50)+(300+50)+100 = 800; Class 10: (500+50)*2+300 = 1400 প্রতিজন
        $this->assertSame(800.0, $rep['rows'][0]['total_due']);
        $this->assertSame(1400.0, $rep['rows'][1]['total_due']);
        $this->assertSame(800.0 + 1400.0 * 2, $rep['total_due']);
        $this->assertSame(700.0, $rep['rows'][0]['overdue_due']);        // পরীক্ষার ১০০ এখনো overdue নয়
        $this->assertCount(3, $rep['rows'][0]['invoices']);

        $only = (new FeeReports())->dues($this->y->id, null, null, null, true, $asOf);
        $this->assertSame(700.0 + 1100.0 * 2, $only['total_due']);       // শুধু overdue ইনভয়েস
        $this->assertCount(2, $only['rows'][0]['invoices']);

        $exam = (new FeeReports())->dues($this->y->id, null, null, 'exam', false, $asOf);
        $this->assertSame(100.0 + 300.0 * 2, $exam['total_due']);

        $cls = (new FeeReports())->dues($this->y->id, $this->cls('KG')->id, null, null, false, $asOf);
        $this->assertSame(1, $cls['students']);

        $withLeft = (new FeeReports())->dues($this->y->id, null, null, null, false, $asOf, true);
        $this->assertSame(4, $withLeft['students']);
    }

    public function test_dues_report_excludes_paid_and_reflects_partial_payments_and_waivers(): void
    {
        $this->structure(['Class 1' => ['monthly' => '400']]);
        $a = $this->admit('Pays all', 'Class 1', 1);
        $b = $this->admit('Pays part', 'Class 1', 2);
        $c = $this->admit('Waived', 'Class 1', 3);
        $this->fees->generateMonthly($this->y->id, '2099-01', '2099-01-10');
        $inv = fn (Student $s) => $s->currentEnrollment()->invoices()->first();
        $pr = User::create(['name' => 'Principal', 'email' => 'p@x.test', 'password' => 'secret']);

        $this->fees->collect($inv($a), 400, $this->acc->id);                // পুরো পরিশোধ (শেষ তারিখ দূর ভবিষ্যতে, তাই আজ চালালেও দেরির ফি নেই; টেস্ট তারিখনির্ভর নয়)
        $this->fees->collect($inv($b), 100, $this->acc->id);
        $this->fees->waive($inv($c), 400, 'Scholarship', $pr->id);

        $rep = (new FeeReports())->dues($this->y->id, null, null, null, false, '2099-01-05');   // শেষ তারিখের আগে
        $names = array_map(fn ($r) => $r['student']->name, $rep['rows']);
        $this->assertSame(['Pays part'], $names);
        $this->assertSame(300.0, $rep['total_due']);
    }

    // ---------------------------------------------------------------- রিপোর্ট: আদায়

    public function test_collection_report_totals_by_type_user_and_day_with_range_filter(): void
    {
        $this->structure(['Class 4' => ['monthly' => '400', 'exam' => '200']]);
        $s1 = $this->admit('S1', 'Class 4', 1);
        $s2 = $this->admit('S2', 'Class 4', 2);
        $acc2 = User::create(['name' => 'Second Accountant', 'email' => 'a2@x.test', 'password' => 'secret']);
        $this->fees->generateMonthly($this->y->id, '2027-12', '2099-12-10', null, null, $this->acc->id);   // দূর ভবিষ্যতের তারিখ: দেরির ফি নেই
        $this->fees->generateExam($this->y->id, 'Final', '2099-12-20', null, null, $this->acc->id);

        $m1 = $s1->currentEnrollment()->invoices()->where('fee_type', 'monthly')->first();
        $e2 = $s2->currentEnrollment()->invoices()->where('fee_type', 'exam')->first();
        $p1 = $this->fees->collect($m1, 400, $this->acc->id);
        $p2 = $this->fees->collect($e2, 150, $acc2->id, 'part');
        DB::table('fee_payments')->where('id', $p1->id)->update(['paid_at' => '2027-03-05 10:00:00']);
        DB::table('fee_payments')->where('id', $p2->id)->update(['paid_at' => '2027-03-06 11:30:00']);

        $rep = (new FeeReports())->collection('2027-03-05', '2027-03-06');
        $this->assertSame(550.0, $rep['total']);
        $this->assertSame(2, $rep['count']);
        $this->assertSame(['Monthly tuition' => 400.0, 'Exam fee' => 150.0], $rep['by_type']);
        $this->assertSame(['Accountant' => 400.0, 'Second Accountant' => 150.0], $rep['by_user']);
        $this->assertSame(['2027-03-05' => 400.0, '2027-03-06' => 150.0], $rep['by_day']);

        $day1 = (new FeeReports())->collection('2027-03-05', '2027-03-05');
        $this->assertSame(400.0, $day1['total']);
        $swapped = (new FeeReports())->collection('2027-03-06', '2027-03-05');      // উল্টো তারিখ ঠিক হয়ে যায়
        $this->assertSame(550.0, $swapped['total']);
        $this->assertSame(150.0, (new FeeReports())->collection('2027-03-01', '2027-03-31', $acc2->id)['total']);
        $this->assertSame(0.0, (new FeeReports())->collection('2027-04-01', '2027-04-30')['total']);
    }

    public function test_csv_has_bom_headers_and_blocks_formula_injection(): void
    {
        $csv = FeeReports::csv(['A', 'B'], [['=1+1', 'ok'], ['x,y', '"q"']]);
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString("A,B\n", $csv);
        $this->assertStringContainsString("'=1+1,ok", $csv);              // সূত্র নিষ্ক্রিয়
        $this->assertStringContainsString('"x,y"', $csv);

        $this->structure(['Class 1' => ['monthly' => '400']]);
        $this->admit('Csv Kid', 'Class 1', 1);
        $this->fees->generateMonthly($this->y->id, '2027-01', '2027-01-10');
        [$h, $rows] = FeeReports::duesCsv((new FeeReports())->dues($this->y->id, null, null, null, false, '2027-02-01'));
        $this->assertSame('Student ID', $h[0]);
        $this->assertCount(1, $rows);
        $this->assertSame('450.00', $rows[0][9]);                        // 400 + 50 দেরির ফি
        $this->assertSame('Overdue', $rows[0][10]);
    }

    // ---------------------------------------------------------------- প্রিভিউ ও কপি

    public function test_dry_run_creates_nothing_but_reports_what_would_happen(): void
    {
        $this->structure(['Class 2' => ['monthly' => '350']]);
        $this->admit('A', 'Class 2', 1);
        $this->admit('B', 'Class 2', 2);
        $this->admit('C', 'Class 7', 1);
        $r = $this->fees->generateMonthly($this->y->id, '2027-02', '2027-02-10', null, null, null, true);
        $this->assertSame(['created' => 2, 'skipped' => 0, 'no_fee' => 1, 'amount' => 700.0], $r);
        $this->assertSame(0, FeeInvoice::count());
        $this->fees->generateMonthly($this->y->id, '2027-02', '2027-02-10');
        $again = $this->fees->generateMonthly($this->y->id, '2027-02', '2027-02-10', null, null, null, true);
        $this->assertSame(['created' => 0, 'skipped' => 2, 'no_fee' => 1, 'amount' => 0.0], $again);
        $this->assertSame(2, FeeInvoice::count());
    }

    public function test_copy_structure_to_a_new_year_keeps_existing_cells(): void
    {
        $this->structure(['Class 1' => ['monthly' => '300', 'exam' => '100'], 'KG' => ['monthly' => '250']]);
        $y2 = AcademicYear::create(['name' => '2028', 'starts_on' => '2028-01-01', 'ends_on' => '2028-12-31', 'is_current' => false]);
        $c1 = $this->cls('Class 1')->id;
        $this->fees->saveStructure($y2->id, [$c1 => ['monthly' => '999']]);          // নতুন বছরে আগে থেকেই বসানো
        $this->assertSame(2, $this->fees->copyStructure($this->y->id, $y2->id));     // exam + KG monthly
        $this->assertSame(999.0, $this->fees->structureAmount($y2->id, $c1, 'monthly'));   // বদলায়নি
        $this->assertSame(100.0, $this->fees->structureAmount($y2->id, $c1, 'exam'));
        $this->assertSame(250.0, $this->fees->structureAmount($y2->id, $this->cls('KG')->id, 'monthly'));
        $this->assertSame(0, $this->fees->copyStructure($this->y->id, $y2->id));    // আবার চালালে কিছু যোগ হয় না
        $this->expectException(DomainException::class);
        $this->fees->copyStructure($y2->id, $y2->id);
    }
}
