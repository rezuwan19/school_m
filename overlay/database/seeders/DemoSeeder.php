<?php

namespace Database\Seeders;

use App\Models\AcademicYear;
use App\Models\Exam;
use App\Models\Section;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudyGroup;
use App\Models\Subject;
use App\Models\User;
use App\Services\Domain\EnrollmentService;
use App\Services\Domain\PersonRegistry;
use App\Services\Fees\FeeService;
use App\Services\Fees\FeeType;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * টেস্টের জন্য নমুনা ডেটা: টিচার, ৬ জন শিক্ষার্থী (২০২৫: ৯ম, ২০২৬: ১০ম), আগের রেজাল্ট, ফি, বকেয়া, ছাড়।
 * সবার পাসওয়ার্ড: ChangeMe123!
 */
class DemoSeeder extends Seeder
{
    private const PASSWORD = 'ChangeMe123!';

    public function run(): void
    {
        if (Student::query()->exists()) {
            $this->command?->warn('Demo data already exists; nothing was done.');

            return;
        }
        $reg = new PersonRegistry();
        $enr = new EnrollmentService();
        $fees = new FeeService();

        $y25 = AcademicYear::firstOrCreate(['name' => '2025'], ['starts_on' => '2025-01-01', 'ends_on' => '2025-12-31', 'is_current' => false]);
        $y26 = AcademicYear::firstOrCreate(['name' => '2026'], ['starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'is_current' => true]);
        AcademicYear::query()->where('id', '!=', $y26->id)->update(['is_current' => false]);
        $sci = StudyGroup::where('name', 'SCIENCE')->value('id');
        $sec = fn (string $class) => Section::firstOrCreate(['school_class_id' => SchoolClass::where('name', $class)->value('id'), 'name' => 'A']);
        $sec9 = $sec('Class 9');
        $sec10 = $sec('Class 10');

        $staff = function (string $email, string $name, string $role): User {
            $u = User::firstOrCreate(['email' => $email], ['name' => $name, 'password' => self::PASSWORD, 'is_active' => true]);
            $u->syncRoles([$role]);

            return $u;
        };
        $principal = $staff('principal@school.test', 'Principal Sir', 'principal');
        $accountant = $staff('accountant@school.test', 'Accountant', 'accountant');

        $teacher = function (string $email, string $name, string $emp) use ($reg) {
            [$u, $t] = $reg->hireTeacher(['name' => $name, 'email' => $email, 'password' => self::PASSWORD], ['employee_no' => $emp, 'designation' => 'Assistant Teacher', 'joined_on' => '2020-01-01']);
            $u->syncRoles(['teacher']);

            return $t;
        };
        $head = $teacher('classteacher@school.test', 'Class Teacher (10-A head)', 'T-001');
        $subj = $teacher('subjectteacher@school.test', 'Physics Teacher (not head)', 'T-002');
        $other = $teacher('otherteacher@school.test', 'Other Teacher (unrelated)', 'T-003');
        $sec10->update(['class_teacher_id' => $head->id]);
        DB::table('class_subject_teacher')->insert([
            'academic_year_id' => $y26->id, 'section_id' => $sec10->id, 'subject_id' => Subject::where('code', '136')->value('id'),
            'teacher_id' => $subj->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $names = ['Rahim Uddin', 'Karim Hossain', 'Fatema Akter', 'Nusrat Jahan', 'Sakib Hasan', 'Mim Chowdhury'];
        $students = [];
        foreach ($names as $i => $n) {
            $s = $reg->admitStudent(
                ['name' => $n, 'father_name' => 'Father of ' . $n, 'mother_name' => 'Mother of ' . $n, 'guardian_phone' => '0171000000' . $i,
                    'date_of_birth' => '2010-0' . ($i + 1) . '-15', 'gender' => $i % 3 === 2 ? 'female' : 'male', 'address' => 'Dhaka', 'admitted_on' => '2019-01-05', 'registration_no' => 'REG-DEMO-' . ($i + 1)],
                ['academic_year_id' => $y25->id, 'section_id' => $sec9->id, 'roll_no' => $i + 1, 'study_group_id' => $sci],
                $principal->id
            );
            $enr->enroll($s, $y26->id, $sec10->id, $i + 1, $sci, 'regular', $principal->id);
            $students[] = $s->fresh();
        }

        // ডেমো ফির তালিকা (২০২৬): প্রতিটি ক্লাসের জন্য। ম্যানেজার "Fees → Fee structure" থেকে বদলাতে পারবেন।
        foreach (SchoolClass::all() as $c) {
            foreach ([FeeType::MONTHLY => 300 + 20 * $c->numeric_level, FeeType::ADMISSION => 1000, FeeType::EXAM => 300, FeeType::SESSION => 500] as $type => $amount) {
                DB::table('fee_structures')->insert(['academic_year_id' => $y26->id, 'school_class_id' => $c->id, 'fee_type' => $type, 'amount' => $amount, 'created_at' => now(), 'updated_at' => now()]);
            }
        }

        // আগের বছরের (২০২৫) রেজাল্ট: ভিন্ন ভিন্ন মান
        $exam25 = Exam::create(['academic_year_id' => $y25->id, 'name' => 'Annual 2025']);
        foreach ($students as $i => $s) {
            $this->marks($s->enrollments()->where('academic_year_id', $y25->id)->value('id'), $exam25->id, [0.92, 0.84, 0.76, 0.68, 0.6, 0.52][$i]);
        }

        // বকেয়া/পেমেন্ট/ছাড়
        foreach ($students as $s) {
            $e = $s->currentEnrollment();
            // দেরির ফি শুধু মাসিক বেতনে লাগে; পরীক্ষার ফিতে লাগে না
            $fees->createInvoice($e, 'Tuition January', 500, today()->subDays(40)->toDateString(), $accountant->id, FeeType::MONTHLY, '2026-01');
            $fees->createInvoice($e, 'Tuition February', 500, today()->subDays(10)->toDateString(), $accountant->id, FeeType::MONTHLY, '2026-02');
            $fees->createInvoice($e, 'Exam fee', 300, today()->addDays(10)->toDateString(), $accountant->id, FeeType::EXAM, 'demo exam');
        }
        $inv = fn (Student $s, string $title) => $s->currentEnrollment()->invoices()->where('title', $title)->first();
        // ১ম: সব পরিশোধ (জানুয়ারি ও ফেব্রুয়ারি দেরির ফিসহ)
        foreach (['Tuition January', 'Tuition February', 'Exam fee'] as $t) {
            $i = $inv($students[0], $t);
            $fees->collect($i, $fees->summary($i)['due'], $accountant->id);
        }
        // ২য়: আংশিক পরিশোধ
        $fees->collect($inv($students[1], 'Tuition January'), 200, $accountant->id);
        // ৩য়: ছাড় (কারণসহ)
        $fees->waive($inv($students[2], 'Tuition January'), 100, 'Poor family', $principal->id);
        // বাকিদের কোনো পেমেন্ট নেই → বকেয়া

        $this->command?->info('Demo data created. Password for everyone: ' . self::PASSWORD);
        $this->command?->table(['ID', 'Name', 'Class'], array_map(fn ($s) => [$s->uid, $s->name, 'Class 10-A'], $students));
        $this->command?->table(['Login', 'Role'], [
            ['admin@school.test', 'super_admin'], ['principal@school.test', 'principal'], ['accountant@school.test', 'accountant'],
            ['classteacher@school.test', 'teacher (class head of 10-A)'], ['subjectteacher@school.test', 'teacher (Physics only)'], ['otherteacher@school.test', 'teacher (unrelated)'],
        ]);
    }

    private function marks(int $enrollmentId, int $examId, float $fraction): void
    {
        foreach (Subject::all() as $sub) {
            DB::table('marks')->insert([
                'enrollment_id' => $enrollmentId, 'exam_id' => $examId, 'subject_id' => $sub->id,
                'cq' => $sub->board_cq > 0 ? round($sub->board_cq * $fraction) : null,
                'mcq' => $sub->board_mcq > 0 ? round($sub->board_mcq * $fraction) : null,
                'practical' => $sub->board_practical > 0 ? round($sub->board_practical * $fraction) : null,
                'is_absent' => false, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }
}
