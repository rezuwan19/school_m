<?php

namespace Tests\Feature;

use App\Models\Student;
use App\Models\Teacher;
use App\Services\Domain\ScanProfile;
use App\Services\Fees\FeeService;
use App\Services\Identity\UidGenerator;
use Database\Seeders\BdClassesSeeder;
use Database\Seeders\BdSecondarySubjectsSeeder;
use Database\Seeders\CoreAccessSeeder;
use Database\Seeders\DemoSeeder;
use Database\Seeders\GradingSeeder;
use Database\Seeders\PermissionsSeeder;
use Database\Seeders\RolesSeeder;
use Database\Seeders\SchoolSettingsSeeder;
use Database\Seeders\StudyGroupsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** ডেমো ডেটা ঠিকমতো তৈরি হয় এবং ম্যানুয়াল টেস্টে যা দেখার কথা তা-ই দেখায় */
class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $base = [BdClassesSeeder::class, StudyGroupsSeeder::class, BdSecondarySubjectsSeeder::class, GradingSeeder::class, SchoolSettingsSeeder::class];
        if (class_exists(\Spatie\Permission\Models\Role::class)) {
            array_unshift($base, RolesSeeder::class, PermissionsSeeder::class, CoreAccessSeeder::class);
        }
        foreach ($base as $s) {
            $this->seed($s);
        }
        $this->seed(DemoSeeder::class);
    }

    public function test_demo_world_is_what_the_manual_checklist_expects(): void
    {
        $this->assertSame(6, Student::count());
        $this->assertSame(3, Teacher::count());
        foreach (Student::all() as $s) {
            $this->assertTrue(UidGenerator::isValid($s->uid));
            $this->assertCount(2, $s->enrollments);                      // ৯ম (২০২৫) + ১০ম (২০২৬)
        }
        $students = Student::orderBy('id')->get();
        $p = new ScanProfile();

        // ১ম শিক্ষার্থী: সব পরিশোধ → বকেয়া নেই (দেরির ফিসহ পরিশোধ হয়েছে)
        $acc0 = $p->forStudent($students[0], ['accountant'])['data'];
        $this->assertFalse($acc0['dues_status']['has_due']);
        $this->assertGreaterThan(0, count($acc0['payments']));
        // ২য়: আংশিক; ৪র্থ: কিছুই দেয়নি, দেরির ফি যুক্ত হয়েছে
        $this->assertTrue($p->forStudent($students[1], ['accountant'])['data']['dues_status']['has_due']);
        $d3 = $p->forStudent($students[3], ['accountant'])['data']['dues_detail'];
        $this->assertSame(1300.0 + 100.0, $d3['total_due']);              // 500+500+300 + দেরির ফি ৫০+৫০
        // ৩য়: ছাড় পেয়েছে
        $this->assertSame(1, DB::table('fee_waivers')->count());
        // আগের বছরের রেজাল্ট সবার আছে এবং সবাই PASS
        foreach ($students as $s) {
            $r = $p->forStudent($s, ['principal'])['data']['results'];
            $this->assertCount(1, $r);
            $this->assertSame('PASS', $r[0]['status']);
        }
        $top = $p->forStudent($students[0], ['principal'])['data']['results'][0]['gpa'];
        $low = $p->forStudent($students[5], ['principal'])['data']['results'][0]['gpa'];
        $this->assertGreaterThan($low, $top);

        $this->assertSame('promoted', $students[0]->events()->pluck('event')->last());
        $this->assertGreaterThan(0, (new FeeService())->summary($students[0]->currentEnrollment()->invoices()->first())['paid']);
    }
}
