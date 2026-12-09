<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\Exam;
use App\Models\FeeInvoice;
use App\Models\Section;
use App\Models\SchoolClass;
use App\Models\Setting;
use App\Models\Student;
use App\Models\StudyGroup;
use App\Models\Subject;
use App\Models\User;
use App\Services\Attendance\AttendanceService;
use App\Services\Domain\EnrollmentService;
use App\Services\Domain\PersonRegistry;
use App\Services\Domain\ScanProfile;
use App\Services\Fees\FeeService;
use App\Services\Fees\FeeType;
use App\Services\Identity\UidGenerator;
use DateTimeImmutable;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Database\Seeders\BdClassesSeeder;
use Database\Seeders\BdSecondarySubjectsSeeder;
use Database\Seeders\GradingSeeder;
use Database\Seeders\StudyGroupsSeeder;
use Tests\TestCase;

/** ডাটাবেসসহ মূল প্রবাহ: আইডি, ইতিহাস, ফি, স্ক্যান-প্রোফাইল, উপস্থিতি, রেজাল্ট */
class DomainFlowTest extends TestCase
{
    use RefreshDatabase;

    private AcademicYear $y25;
    private AcademicYear $y26;
    private PersonRegistry $reg;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(BdClassesSeeder::class);
        $this->seed(StudyGroupsSeeder::class);
        $this->seed(BdSecondarySubjectsSeeder::class);
        $this->seed(GradingSeeder::class);
        $this->y25 = AcademicYear::create(['name' => '2025', 'starts_on' => '2025-01-01', 'ends_on' => '2025-12-31', 'is_current' => false]);
        $this->y26 = AcademicYear::create(['name' => '2026', 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'is_current' => true]);
        $this->reg = new PersonRegistry();
    }

    private function section(string $class, string $name = 'A'): Section
    {
        $c = SchoolClass::where('name', $class)->firstOrFail();

        return Section::firstOrCreate(['school_class_id' => $c->id, 'name' => $name]);
    }

    private function admit(string $name, AcademicYear $y, Section $s, int $roll, ?int $group = null): Student
    {
        return $this->reg->admitStudent(
            ['name' => $name, 'father_name' => 'Father ' . $name, 'mother_name' => 'Mother ' . $name, 'guardian_phone' => '01700000000', 'date_of_birth' => '2010-05-01', 'gender' => 'male', 'address' => 'Dhaka'],
            ['academic_year_id' => $y->id, 'section_id' => $s->id, 'roll_no' => $roll, 'study_group_id' => $group],
        );
    }

    private function user(string $email): User
    {
        return User::create(['name' => $email, 'email' => $email, 'password' => 'secret']);
    }

    private function teacher(string $email, string $emp)
    {
        return $this->reg->hireTeacher(['name' => $email, 'email' => $email, 'password' => 'secret'], ['employee_no' => $emp, 'designation' => 'Assistant Teacher', 'joined_on' => '2020-01-01'])[1];
    }

    // ---------------------------------------------------------------- ইউনিক আইডি

    public function test_uids_are_valid_unique_and_never_reused(): void
    {
        $s9 = $this->section('Class 9');
        $a = $this->admit('A', $this->y25, $s9, 1);
        $b = $this->admit('B', $this->y25, $s9, 2);
        $c = $this->admit('C', $this->y25, $s9, 3);
        foreach ([$a, $b, $c] as $s) {
            $this->assertTrue(UidGenerator::isValid($s->uid), $s->uid);
        }
        $this->assertCount(3, array_unique([$a->uid, $b->uid, $c->uid]));

        $cUid = $c->uid;
        $c->delete();                                    // সফট ডিলিট
        $this->assertTrue(Student::withTrashed()->where('uid', $cUid)->exists());
        $d = $this->admit('D', $this->y25, $s9, 4);
        $this->assertNotSame($cUid, $d->uid);
        $this->assertGreaterThan(UidGenerator::parse($cUid)['number'], UidGenerator::parse($d->uid)['number']);
    }

    public function test_uid_cannot_be_changed(): void
    {
        $a = $this->admit('A', $this->y25, $this->section('Class 9'), 1);
        $this->expectException(LogicException::class);
        $a->update(['uid' => 'S9999990']);
    }

    public function test_record_with_uid_cannot_be_hard_deleted(): void
    {
        $a = $this->admit('A', $this->y25, $this->section('Class 9'), 1);
        $this->expectException(LogicException::class);
        $a->forceDelete();
    }

    public function test_teacher_gets_permanent_uid_with_T_prefix_and_receipts_do_not_share_student_sequence(): void
    {
        $t = $this->teacher('t1@x.test', 'E1');
        $this->assertSame('teacher', UidGenerator::parse($t->uid)['type']);
        $s = $this->admit('A', $this->y25, $this->section('Class 9'), 1);
        $this->assertSame(1, UidGenerator::parse($s->uid)['number']);    // আলাদা ক্রম
        $this->assertSame(1, UidGenerator::parse($t->uid)['number']);
    }

    // ---------------------------------------------------------------- ইতিহাস

    public function test_one_uid_keeps_full_history_across_classes(): void
    {
        $s = $this->admit('Rahim', $this->y25, $this->section('Class 9'), 5, StudyGroup::where('name', 'SCIENCE')->value('id'));
        $uid = $s->uid;
        $svc = new EnrollmentService();
        $e26 = $svc->enroll($s, $this->y26->id, $this->section('Class 10')->id, 3, StudyGroup::where('name', 'SCIENCE')->value('id'));
        $svc->reassign($e26, $this->section('Class 10', 'B')->id, 7);

        $s = Student::where('uid', $uid)->firstOrFail();
        $this->assertCount(2, $s->enrollments);
        $cur = $s->currentEnrollment();
        $this->assertSame('2026', $cur->academicYear->name);
        $this->assertSame(7, (int) $cur->roll_no);
        $this->assertSame('Class 10 - B', $cur->section->label());
        $this->assertSame(['admitted', 'enrolled', 'promoted', 'section_or_roll_changed'], $s->events()->pluck('event')->all());
    }

    public function test_leaving_keeps_uid_and_history_and_readmit_restores(): void
    {
        $s = $this->admit('Rahim', $this->y25, $this->section('Class 9'), 5);
        $this->reg->markLeft($s, today()->toDateString(), 'Transferred');
        $s = Student::where('uid', $s->uid)->first();
        $this->assertSame('left', $s->status);
        $this->assertSame(today()->toDateString(), $s->left_on->toDateString());
        $this->reg->readmit($s);
        $this->assertSame('active', Student::where('uid', $s->uid)->value('status'));
        $this->assertSame(['admitted', 'enrolled', 'left', 'readmitted'], $s->events()->pluck('event')->all());
    }

    public function test_leaving_teacher_disables_login_but_keeps_record(): void
    {
        $t = $this->teacher('t1@x.test', 'E1');
        $this->reg->markLeft($t, null, 'Resigned');
        $this->assertFalse((bool) User::find($t->user_id)->is_active);
        $this->assertSame('left', $t->fresh()->status);
    }

    public function test_enrollment_guards(): void
    {
        $s10 = $this->section('Class 10');
        $a = $this->admit('A', $this->y26, $s10, 1);
        $b = $this->admit('B', $this->y26, $s10, 2);
        $svc = new EnrollmentService();
        try {
            $svc->enroll($a, $this->y26->id, $s10->id, 9);
            $this->fail('double enrollment in one year must fail');
        } catch (DomainException $e) {
            $this->assertStringContainsString('already enrolled', $e->getMessage());
        }
        $this->expectException(DomainException::class);
        $svc->reassign($b->currentEnrollment(), $s10->id, 1);          // রোল ১ আগে থেকেই A-এর
    }

    // ---------------------------------------------------------------- ফি

    public function test_fee_flow_late_fee_partial_payments_receipts_and_waiver(): void
    {
        Setting::put('fees.late_fee_type', 'flat');
        Setting::put('fees.late_fee_amount', '50');
        $acc = $this->user('acc@x.test');
        $principal = $this->user('pr@x.test');
        $s = $this->admit('A', $this->y26, $this->section('Class 10'), 1);
        $e = $s->currentEnrollment();
        $svc = new FeeService();
        $inv = $svc->createInvoice($e, 'Tuition', 500, today()->subDay()->toDateString(), $acc->id, FeeType::MONTHLY, '2026-10');

        $sum = $svc->summary($inv);
        $this->assertSame(550.0, $sum['due']);
        $this->assertTrue($sum['overdue']);

        try {
            $svc->collect($inv, 600, $acc->id);
            $this->fail('overpayment must fail');
        } catch (DomainException $ex) {
            $this->assertStringContainsString('more than the due', $ex->getMessage());
        }

        $p1 = $svc->collect($inv, 200, $acc->id);
        $this->assertSame('R000001', $p1->receipt_no);
        $this->assertSame(350.0, $svc->summary($inv->fresh())['due']);
        $this->assertSame(50.0, (float) $inv->fresh()->late_fee_charged);

        $p2 = $svc->collect($inv->fresh(), 350, $acc->id);
        $this->assertSame('R000002', $p2->receipt_no);
        $paid = $svc->summary($inv->fresh(), '2027-06-01');
        $this->assertSame('paid', $paid['status']);
        $this->assertSame(50.0, $paid['late_fee']);                    // পরিশোধের পর আর বাড়ে না

        $inv2 = $svc->createInvoice($e, 'Tuition 2', 300, today()->subDay()->toDateString(), $acc->id, FeeType::MONTHLY, '2026-11');
        $svc->waive($inv2, 100, 'Poor family', $principal->id);
        $this->assertSame(250.0, $svc->summary($inv2->fresh())['due']);   // 300 + 50 দেরি - 100 ছাড়
        $svc->collect($inv2->fresh(), 250, $acc->id);
        $this->assertSame('paid', $svc->summary($inv2->fresh())['status']);
        $this->assertSame('R000003', DB::table('fee_payments')->orderByDesc('id')->value('receipt_no'));
    }

    public function test_waiver_requires_reason_and_cannot_exceed_due(): void
    {
        $pr = $this->user('pr@x.test');
        $e = $this->admit('A', $this->y26, $this->section('Class 10'), 1)->currentEnrollment();
        $svc = new FeeService();
        $inv = $svc->createInvoice($e, 'T', 100, today()->addDays(5)->toDateString());
        try {
            $svc->waive($inv, 10, '  ', $pr->id);
            $this->fail('empty reason must fail');
        } catch (DomainException $ex) {
            $this->assertStringContainsString('reason', $ex->getMessage());
        }
        $this->expectException(DomainException::class);
        $svc->waive($inv, 500, 'too much', $pr->id);
    }

    public function test_bulk_invoices_skip_left_students(): void
    {
        $sec = $this->section('Class 10');
        $a = $this->admit('A', $this->y26, $sec, 1);
        $this->admit('B', $this->y26, $sec, 2);
        $c = $this->admit('C', $this->y26, $sec, 3);
        $this->reg->markLeft($c);
        $n = (new FeeService())->bulkInvoices($sec->id, $this->y26->id, 'Monthly', 400, today()->addDays(10)->toDateString());
        $this->assertSame(2, $n);
        $this->assertSame(2, FeeInvoice::count());
    }

    // ---------------------------------------------------------------- স্ক্যান-প্রোফাইল (রোল অনুযায়ী)

    public function test_scan_profile_shows_only_what_each_role_may_see(): void
    {
        $sci = StudyGroup::where('name', 'SCIENCE')->value('id');
        $sec = $this->section('Class 10');
        $s = $this->admit('Rahim', $this->y25, $this->section('Class 9'), 5, $sci);
        (new EnrollmentService())->enroll($s, $this->y26->id, $sec->id, 3, $sci);

        $head = $this->teacher('head@x.test', 'E1');
        $subj = $this->teacher('subj@x.test', 'E2');
        $other = $this->teacher('other@x.test', 'E3');
        $sec->update(['class_teacher_id' => $head->id]);
        DB::table('class_subject_teacher')->insert([
            'academic_year_id' => $this->y26->id, 'section_id' => $sec->id, 'subject_id' => Subject::where('code', '136')->value('id'),
            'teacher_id' => $subj->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $acc = $this->user('acc@x.test');
        $fees = new FeeService();
        $inv = $fees->createInvoice($s->currentEnrollment(), 'Tuition', 500, today()->subDays(3)->toDateString(), $acc->id);
        $fees->collect($inv, 100, $acc->id);

        $p = new ScanProfile();
        $keys = fn (array $r) => array_keys($r['data']);

        $this->assertSame(['identity', 'class', 'dues_status', 'dues_detail', 'payments', 'collect_fee'], $keys($p->forStudent($s, ['accountant'])));
        $this->assertSame(['identity', 'contact', 'class', 'admission', 'attendance', 'results', 'history', 'dues_status'], $keys($p->forStudent($s, ['teacher'], $head->id)));
        $this->assertSame(['identity', 'contact', 'class', 'admission', 'attendance'], $keys($p->forStudent($s, ['teacher'], $subj->id)));
        $this->assertSame(['identity', 'class', 'attendance'], $keys($p->forStudent($s, ['teacher'], $other->id)));
        $this->assertSame([], $keys($p->forStudent($s, ['student'])));
        $pr = $p->forStudent($s, ['principal']);
        $this->assertSame(['identity', 'contact', 'class', 'admission', 'attendance', 'results', 'history', 'dues_status', 'dues_detail', 'payments'], $keys($pr));

        $this->assertTrue($pr['data']['dues_status']['has_due']);
        $this->assertSame(400.0, $pr['data']['dues_detail']['total_due']);
        $this->assertSame('2026-01-01' <= today()->toDateString() ? 'Class 10 - A' : '', $pr['data']['class']['label']);
        $this->assertSame(3, (int) $pr['data']['class']['roll']);
        $this->assertCount(2, $pr['data']['history']['enrollments']);
        $this->assertSame('promoted', $pr['data']['history']['events'][2]['event']);
        $this->assertCount(1, $p->forStudent($s, ['accountant'])['data']['collect_fee']['open']);
    }

    // ---------------------------------------------------------------- উপস্থিতি

    public function test_attendance_scan_flow(): void
    {
        $sec = $this->section('Class 10');
        $a = $this->admit('Rahim', $this->y26, $sec, 1);
        $b = $this->admit('Karim', $this->y26, $sec, 2);
        $this->admit('Salam', $this->y26, $sec, 3);
        $left = $this->admit('Gone', $this->y26, $sec, 4);
        $this->reg->markLeft($left);
        $t = $this->teacher('t@x.test', 'E1');
        $svc = new AttendanceService();
        $day = fn (string $t) => new DateTimeImmutable('2026-11-30 ' . $t);

        $r = $svc->scan($a->uid, null, $day('08:03:00'));
        $this->assertTrue($r['ok']);
        $this->assertSame('success', $r['level']);
        $this->assertStringContainsString('Present', $r['message']);
        $this->assertSame('Rahim', $r['name']);

        $this->assertStringContainsString('Duplicate', $svc->scan($a->uid, null, $day('08:03:20'))['message']);
        // Within 20-min check-out cooldown -> Already present
        $this->assertStringContainsString('Already present', $svc->scan($a->uid, null, $day('08:15:00'))['message']);

        $late = $svc->scan(strtolower($b->uid), null, $day('08:30:00'));
        $this->assertSame('warning', $late['level']);
        $this->assertStringContainsString('Late', $late['message']);

        // Emergency early check-out after 20-min cooldown works, and later scan updates Check-out (First-In / Last-Out)
        $this->assertStringContainsString('Check-out', $svc->scan($a->uid, null, $day('10:30:00'))['message']);
        $this->assertStringContainsString('Check-out', $svc->scan($a->uid, null, $day('12:30:00'))['message']);

        $this->assertFalse($svc->scan('garbage', null, $day('08:00:00'))['ok']);
        $this->assertStringContainsString('Unknown', $svc->scan(UidGenerator::format('S', 9999), null, $day('08:00:00'))['message']);
        $this->assertStringContainsString('Left', $svc->scan($left->uid, null, $day('08:00:00'))['message']);
        $this->assertTrue($svc->scan($t->uid, null, $day('07:50:00'))['ok']);

        $rows = $svc->sectionReport($sec->id, $this->y26->id, '2026-11-30');
        $this->assertSame(['present', 'late', 'absent'], array_column($rows, 'status'));   // Left বাদ
        $this->assertSame('12:30', $rows[0]['check_out']);
        $this->assertSame(2, Attendance::where('person_type', 'student')->count());
        $this->assertSame(1, Attendance::where('person_type', 'teacher')->count());
    }

    // ---------------------------------------------------------------- রেজাল্ট ও বিষয় বাছাই

    private function enterMarks(int $enrollmentId, int $examId, float $fraction, array $skipCodes = []): void
    {
        foreach (Subject::all() as $sub) {
            if (in_array($sub->code, $skipCodes, true)) {
                continue;
            }
            DB::table('marks')->insert([
                'enrollment_id' => $enrollmentId, 'exam_id' => $examId,
                'cq' => $sub->board_cq > 0 ? round($sub->board_cq * $fraction) : null,
                'mcq' => $sub->board_mcq > 0 ? round($sub->board_mcq * $fraction) : null,
                'practical' => $sub->board_practical > 0 ? round($sub->board_practical * $fraction) : null,
                'is_absent' => false, 'created_at' => now(), 'updated_at' => now(),
            ] + ['subject_id' => $sub->id]);
        }
    }

    public function test_previous_results_appear_in_profile_and_use_the_ported_engine(): void
    {
        $sci = StudyGroup::where('name', 'SCIENCE')->value('id');
        $s = $this->admit('Rahim', $this->y25, $this->section('Class 9'), 5, $sci);
        (new EnrollmentService())->enroll($s, $this->y26->id, $this->section('Class 10')->id, 3, $sci);
        $exam = Exam::create(['academic_year_id' => $this->y25->id, 'name' => 'Annual 2025']);
        $e25 = $s->enrollments()->where('academic_year_id', $this->y25->id)->first();
        $this->enterMarks($e25->id, $exam->id, 0.85);

        $res = (new ScanProfile())->forStudent($s, ['principal'])['data']['results'];
        $this->assertCount(1, $res);
        $this->assertSame('Annual 2025', $res[0]['exam']);
        $this->assertSame('2025', $res[0]['year']);
        $this->assertSame('PASS', $res[0]['status']);
        $this->assertEqualsWithDelta(5.0, $res[0]['gpa'], 1e-9);
        $this->assertSame('A+', $res[0]['letter']);
        $names = array_column($res[0]['units'], 'name');
        $this->assertContains('BANGLA', $names);      // ১ম+২য় পত্র একটি বিষয়
        $this->assertContains('ENGLISH', $names);
    }

    public function test_incomplete_marks_give_incomplete_result_and_failing_part_fails(): void
    {
        $sci = StudyGroup::where('name', 'SCIENCE')->value('id');
        $s = $this->admit('Rahim', $this->y25, $this->section('Class 9'), 5, $sci);
        $exam = Exam::create(['academic_year_id' => $this->y25->id, 'name' => 'Half-yearly']);
        $e = $s->currentEnrollment();
        $this->enterMarks($e->id, $exam->id, 0.85, ['109']);                 // গণিতের নম্বর ইনপুট হয়নি
        $r = (new ScanProfile())->forStudent($s, ['principal'])['data']['results'][0];
        $this->assertSame('INCOMPLETE', $r['status']);
        $this->assertNull($r['gpa']);

        DB::table('marks')->insert(['enrollment_id' => $e->id, 'exam_id' => $exam->id, 'subject_id' => Subject::where('code', '109')->value('id'),
            'cq' => 10, 'mcq' => 5, 'practical' => null, 'is_absent' => false, 'created_at' => now(), 'updated_at' => now()]);
        $f = (new ScanProfile())->forStudent($s, ['principal'])['data']['results'][0];
        $this->assertSame('FAIL', $f['status']);                              // ১৫/১০০ = ফেল
        $this->assertEqualsWithDelta(0.0, $f['gpa'], 1e-9);
    }

    public function test_optional_subject_choice_is_validated_and_stored(): void
    {
        $sci = StudyGroup::where('name', 'SCIENCE')->value('id');
        $s = $this->admit('Rahim', $this->y25, $this->section('Class 9'), 5, $sci);
        $e = $s->currentEnrollment();
        $svc = new EnrollmentService();
        $bio = Subject::where('code', '138')->value('id');
        $hm = Subject::where('code', '126')->value('id');
        $agri = Subject::where('code', '134')->value('id');

        try {
            $svc->setSubjects($e, [$bio, $hm], []);
            $this->fail('science must pick exactly 1 main');
        } catch (DomainException $ex) {
            $this->assertStringContainsString('exactly 1', $ex->getMessage());
        }
        $svc->setSubjects($e, [$hm], [$bio]);
        $rows = DB::table('enrollment_subjects')->where('enrollment_id', $e->id)->orderBy('role')->get();
        $this->assertSame(['main', 'optional'], $rows->pluck('role')->all());
        $this->assertSame([$hm, $bio], $rows->pluck('subject_id')->map(fn ($i) => (int) $i)->all());
        $svc->setSubjects($e, [$agri], []);                                   // বদলানো যায়, আগেরটা মুছে যায়
        $this->assertCount(1, DB::table('enrollment_subjects')->where('enrollment_id', $e->id)->get());
        $this->assertContains('subjects_changed', $s->events()->pluck('event')->all());
    }
}
