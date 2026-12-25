<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\Enrollment;
use App\Models\SchoolClass;
use App\Models\SchoolHoliday;
use App\Models\Section;
use App\Models\Setting;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\TeacherLeave;
use App\Models\User;
use Database\Seeders\CoreAccessSeeder;
use Database\Seeders\PermissionsSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class AttendanceLandscapePrintTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolesSeeder::class, PermissionsSeeder::class, CoreAccessSeeder::class]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_all_four_periods_render_a4_landscape_sheet_and_pdf_for_teachers_and_students(): void
    {
        Setting::put('attendance.weekly_holidays', 'fri');
        Setting::put('attendance.half_day_weekday', 'sat');
        Setting::put('attendance.half_day_end_time', '13:00');
        Setting::put('school.time_format', '12h');

        $principal = User::factory()->create(['name' => 'Principal Admin', 'is_active' => true]);
        $principal->assignRole('principal');

        $t1User = User::factory()->create(['name' => 'MD ALAMGIR HOSSAIN', 'is_active' => true]);
        $t1User->assignRole('teacher');
        $teacher1 = Teacher::create([
            'user_id' => $t1User->id,
            'uid' => 'T0000101',
            'employee_no' => 'EMP-101',
            'designation' => 'Senior Teacher',
            'joined_on' => '2025-01-01',
            'status' => 'active',
        ]);

        $t2User = User::factory()->create(['name' => 'DULAL CHANDRA DAS', 'is_active' => true]);
        $t2User->assignRole('teacher');
        $teacher2 = Teacher::create([
            'user_id' => $t2User->id,
            'uid' => 'T0000102',
            'employee_no' => 'EMP-102',
            'designation' => 'Assistant Teacher',
            'joined_on' => '2025-01-01',
            'status' => 'active',
        ]);

        $year = AcademicYear::create([
            'name' => '2026',
            'starts_on' => '2026-01-01',
            'ends_on' => '2026-12-31',
            'is_current' => true,
        ]);
        $cls = SchoolClass::create(['name' => 'Class 6', 'numeric_level' => 6]);
        $sec = Section::create(['school_class_id' => $cls->id, 'name' => 'A', 'class_teacher_id' => $teacher1->id]);
        $student = Student::create(['uid' => 'S0000601', 'name' => 'MD TANVIR AHMED', 'status' => 'active']);
        Enrollment::create([
            'student_id' => $student->id,
            'academic_year_id' => $year->id,
            'section_id' => $sec->id,
            'roll_no' => 1,
        ]);

        // Anchor dates in the past relative to today() or within the current month/year so elapsed days are deterministic
        $refMonthStart = today()->copy()->startOfMonth();
        // Pick a Saturday in the past (at least 7 days ago if early in month, or within current week)
        $saturday = today()->copy()->startOfWeek(Carbon::SATURDAY);
        if ($saturday->gt(today())) {
            $saturday->subWeek();
        }
        $sunday = $saturday->copy()->addDay();
        if ($sunday->gt(today())) {
            $saturday->subWeek();
            $sunday = $saturday->copy()->addDay();
        }
        $tuesday = $saturday->copy()->addDays(3);
        $wednesday = $saturday->copy()->addDays(4);

        $satStr = $saturday->toDateString();
        $sunStr = $sunday->toDateString();
        $tueStr = $tuesday->toDateString();
        $wedStr = $wednesday->toDateString();
        $monthStr = $saturday->format('Y-m');
        $yearNum = (int) $saturday->year;

        // Custom holiday on Wednesday
        SchoolHoliday::create([
            'holiday_date' => $wedStr,
            'title' => 'Victory Day Holiday',
            'type' => 'government',
        ]);

        // Teacher 1 present on Saturday (Half-Day) and Sunday
        Attendance::create([
            'person_type' => 'teacher',
            'person_id' => $teacher1->id,
            'attendance_date' => $satStr,
            'status' => 'present',
            'check_in_at' => $satStr . ' 08:40:00',
            'check_out_at' => $satStr . ' 13:05:00',
            'worked_minutes' => 265,
            'source' => 'biometric',
        ]);
        Attendance::create([
            'person_type' => 'teacher',
            'person_id' => $teacher1->id,
            'attendance_date' => $sunStr,
            'status' => 'late',
            'late_minutes' => 18,
            'check_in_at' => $sunStr . ' 09:03:00',
            'check_out_at' => $sunStr . ' 16:08:00',
            'worked_minutes' => 425,
            'source' => 'barcode',
        ]);

        // Teacher 2 on TeacherLeave on Tuesday
        TeacherLeave::create([
            'teacher_id' => $teacher2->id,
            'leave_date' => $tueStr,
            'leave_type' => 'casual',
            'reason' => 'Family Event',
        ]);

        // Student present on Saturday & Sunday
        Attendance::create([
            'person_type' => 'student',
            'person_id' => $student->id,
            'attendance_date' => $satStr,
            'status' => 'present',
            'check_in_at' => $satStr . ' 07:55:00',
            'check_out_at' => $satStr . ' 13:00:00',
            'source' => 'barcode',
        ]);
        Attendance::create([
            'person_type' => 'student',
            'person_id' => $student->id,
            'attendance_date' => $sunStr,
            'status' => 'present',
            'check_in_at' => $sunStr . ' 08:02:00',
            'check_out_at' => $sunStr . ' 13:30:00',
            'source' => 'barcode',
        ]);

        // 1. Print Center includes 4 periods
        $this->actingAs($principal)->get('/attendance/print')
            ->assertOk()
            ->assertSee('Weekly')
            ->assertSee('Monthly')
            ->assertSee('Yearly');

        // 2. DAILY Sheet & PDF (Teachers + Students, show_times=1 vs show_times=0)
        $tDailySheet = $this->actingAs($principal)->get("/attendance/print/sheet?type=teacher&period=daily&date={$satStr}&show_times=1");
        $tDailySheet->assertOk()
            ->assertSee('size: A4 landscape', false)
            ->assertSee('MD ALAMGIR HOSSAIN')
            ->assertSee('08:40 AM')
            ->assertSee('01:05 PM')
            ->assertSee('Half-Day (01:00 PM)');

        $tDailyNoTimes = $this->actingAs($principal)->get("/attendance/print/sheet?type=teacher&period=daily&date={$satStr}&show_times=0");
        $tDailyNoTimes->assertOk()
            ->assertDontSee('08:40 AM');

        $tDailyPdf = $this->actingAs($principal)->get("/attendance/print/pdf?type=teacher&period=daily&date={$satStr}&show_times=1");
        $tDailyPdf->assertOk();
        $tDailyPdf->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-1.4', $tDailyPdf->getContent());
        $this->assertStringContainsString('/MediaBox [0 0 842.00 595.00]', $tDailyPdf->getContent());
        $this->assertStringContainsString('08:40 AM', $tDailyPdf->getContent());

        $sDailySheet = $this->actingAs($principal)->get("/attendance/print/sheet?type=student&period=daily&date={$sunStr}&section_id={$sec->id}&show_times=1");
        $sDailySheet->assertOk()
            ->assertSee('MD TANVIR AHMED')
            ->assertSee('08:02 AM')
            ->assertSee('01:30 PM');

        $sDailyPdf = $this->actingAs($principal)->get("/attendance/print/pdf?type=student&period=daily&date={$sunStr}&section_id={$sec->id}");
        $sDailyPdf->assertOk();
        $this->assertStringContainsString('/MediaBox [0 0 842.00 595.00]', $sDailyPdf->getContent());

        // 3. WEEKLY (Sat-Fri) Sheet & PDF (with Half-Day, Holiday, Leave markers, and 12h times)
        $tWeeklySheet = $this->actingAs($principal)->get("/attendance/print/sheet?type=teacher&period=weekly&week_start={$satStr}&show_times=1");
        $tWeeklySheet->assertOk()
            ->assertSee('WEEKLY TEACHER & STAFF ATTENDANCE MATRIX')
            ->assertSee('Half-Day')
            ->assertSee('08:40 AM')
            ->assertSee('01:05 PM')
            ->assertSee('Victory Day Holiday')
            ->assertSee('LV');

        $tWeeklyNoTimes = $this->actingAs($principal)->get("/attendance/print/sheet?type=teacher&period=weekly&week_start={$satStr}&show_times=0");
        $tWeeklyNoTimes->assertOk()
            ->assertSee('WEEKLY TEACHER & STAFF ATTENDANCE MATRIX')
            ->assertDontSee('08:40 AM');

        $tWeeklyPdf = $this->actingAs($principal)->get("/attendance/print/pdf?type=teacher&period=weekly&week_start={$satStr}&show_times=1");
        $tWeeklyPdf->assertOk();
        $this->assertStringStartsWith('%PDF-1.4', $tWeeklyPdf->getContent());
        $this->assertStringContainsString('/MediaBox [0 0 842.00 595.00]', $tWeeklyPdf->getContent());

        $sWeeklySheet = $this->actingAs($principal)->get("/attendance/print/sheet?type=student&period=weekly&week_start={$satStr}&section_id={$sec->id}");
        $sWeeklySheet->assertOk()
            ->assertSee('WEEKLY STUDENT ATTENDANCE MATRIX')
            ->assertSee('MD TANVIR AHMED')
            ->assertSee('07:55 AM');

        $sWeeklyPdf = $this->actingAs($principal)->get("/attendance/print/pdf?type=student&period=weekly&week_start={$satStr}&section_id={$sec->id}");
        $sWeeklyPdf->assertOk();
        $this->assertStringContainsString('/MediaBox [0 0 842.00 595.00]', $sWeeklyPdf->getContent());

        // 4. MONTHLY Full (1-31) and Split (1-15 / 16-31) Sheet & PDF
        $tMonthFull = $this->actingAs($principal)->get("/attendance/print/sheet?type=teacher&period=monthly&month={$monthStr}&month_layout=full&show_times=1");
        $tMonthFull->assertOk()
            ->assertSee('MONTHLY TEACHER & STAFF ATTENDANCE MATRIX')
            ->assertSee('8:40a')
            ->assertSee('1:05p')
            ->assertSee('LV');

        $tMonthSplit = $this->actingAs($principal)->get("/attendance/print/sheet?type=teacher&period=monthly&month={$monthStr}&month_layout=split&show_times=1");
        $tMonthSplit->assertOk()
            ->assertSee('Days 01')
            ->assertSee('Days 16')
            ->assertSee('8:40a');

        $tMonthPdf = $this->actingAs($principal)->get("/attendance/print/pdf?type=teacher&period=monthly&month={$monthStr}&show_times=1");
        $tMonthPdf->assertOk();
        $this->assertStringStartsWith('%PDF-1.4', $tMonthPdf->getContent());
        $this->assertStringContainsString('/MediaBox [0 0 842.00 595.00]', $tMonthPdf->getContent());
        $this->assertStringContainsString('Days 01-15', $tMonthPdf->getContent());

        $sMonthSheet = $this->actingAs($principal)->get("/attendance/print/sheet?type=student&period=monthly&month={$monthStr}&section_id={$sec->id}&month_layout=full&show_times=1");
        $sMonthSheet->assertOk()
            ->assertSee('MONTHLY STUDENT ATTENDANCE SUMMARY & MATRIX')
            ->assertSee('7:55a');

        $sMonthPdf = $this->actingAs($principal)->get("/attendance/print/pdf?type=student&period=monthly&month={$monthStr}&section_id={$sec->id}");
        $sMonthPdf->assertOk();
        $this->assertStringContainsString('/MediaBox [0 0 842.00 595.00]', $sMonthPdf->getContent());

        // 5. YEARLY (Jan-Dec) Sheet & PDF
        $tYearlySheet = $this->actingAs($principal)->get("/attendance/print/sheet?type=teacher&period=yearly&year={$yearNum}");
        $tYearlySheet->assertOk()
            ->assertSee("YEARLY TEACHER & STAFF ATTENDANCE MATRIX ({$yearNum})")
            ->assertSee('Jan')
            ->assertSee('Dec');

        $tYearlyPdf = $this->actingAs($principal)->get("/attendance/print/pdf?type=teacher&period=yearly&year={$yearNum}");
        $tYearlyPdf->assertOk();
        $this->assertStringStartsWith('%PDF-1.4', $tYearlyPdf->getContent());
        $this->assertStringContainsString('/MediaBox [0 0 842.00 595.00]', $tYearlyPdf->getContent());

        $sYearlySheet = $this->actingAs($principal)->get("/attendance/print/sheet?type=student&period=yearly&year={$yearNum}&section_id={$sec->id}");
        $sYearlySheet->assertOk()
            ->assertSee("YEARLY STUDENT ATTENDANCE MATRIX ({$yearNum})")
            ->assertSee('MD TANVIR AHMED');

        $sYearlyPdf = $this->actingAs($principal)->get("/attendance/print/pdf?type=student&period=yearly&year={$yearNum}&section_id={$sec->id}");
        $sYearlyPdf->assertOk();
        $this->assertStringContainsString('/MediaBox [0 0 842.00 595.00]', $sYearlyPdf->getContent());
    }

    public function test_access_control_and_headmaster_privacy_for_delegated_computer_operator(): void
    {
        $principal = User::factory()->create(['name' => 'Principal User', 'is_active' => true]);
        $principal->assignRole('principal');

        $headUser = User::factory()->create(['name' => 'Headmaster Secret Sir', 'is_active' => true]);
        $headUser->assignRole('head_teacher');
        $headTeacher = Teacher::create([
            'user_id' => $headUser->id,
            'uid' => 'T0000901',
            'employee_no' => 'EMP-901',
            'designation' => 'Headmaster',
            'status' => 'active',
        ]);

        $tUser = User::factory()->create(['name' => 'Visible Assistant Teacher', 'is_active' => true]);
        $tUser->assignRole('teacher');
        $teacher = Teacher::create([
            'user_id' => $tUser->id,
            'uid' => 'T0000902',
            'employee_no' => 'EMP-902',
            'designation' => 'Assistant Teacher',
            'status' => 'active',
        ]);

        $opUser = User::factory()->create(['name' => 'Delegated Operator', 'is_active' => true]);
        $opUser->assignRole('computer_operator');
        $opStaff = Teacher::create([
            'user_id' => $opUser->id,
            'uid' => 'T0000903',
            'employee_no' => 'EMP-903',
            'designation' => 'Computer Operator',
            'staff_category' => 'staff',
            'status' => 'active',
        ]);

        $date = today()->toDateString();
        $month = today()->format('Y-m');

        // 1. Computer Operator denied by default
        $this->actingAs($opUser)->get("/attendance/print/sheet?type=teacher&period=daily&date={$date}")->assertForbidden();
        $this->actingAs($opUser)->get("/attendance/print/pdf?type=teacher&period=daily&date={$date}")->assertForbidden();

        // 2. Principal & Headmaster can access sheets (Principal sees Headmaster row; Headmaster cannot see own row)
        $this->actingAs($principal)->get("/attendance/print/sheet?type=teacher&period=daily&date={$date}")
            ->assertOk()
            ->assertSee($headTeacher->uid)
            ->assertSee('Headmaster Secret Sir')
            ->assertSee('Visible Assistant Teacher');

        $this->actingAs($headUser)->get("/attendance/print/sheet?type=teacher&period=daily&date={$date}")
            ->assertOk()
            ->assertDontSee($headTeacher->uid)
            ->assertSee('Visible Assistant Teacher');

        // 3. Delegate attendance.print to Computer Operator
        $this->actingAs($principal)
            ->post("/teachers/{$opStaff->uid}/attendance-print-access", ['allow_attendance_print' => 1])
            ->assertRedirect();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $opUser->refresh();

        // Delegated Operator CAN access Print Center and Sheets (200),
        // BUT Headmaster MUST be excluded from Print Center dropdown AND sheets, and 403 on Headmaster individual sheet!
        $this->actingAs($opUser)->get('/attendance/print')
            ->assertOk()
            ->assertDontSee($headTeacher->uid)
            ->assertDontSee('Headmaster Secret Sir')
            ->assertSee('Visible Assistant Teacher');

        $this->actingAs($opUser)->get("/attendance/print/sheet?type=teacher&period=monthly&month={$month}")
            ->assertOk()
            ->assertDontSee($headTeacher->uid)
            ->assertDontSee('Headmaster Secret Sir')
            ->assertSee('Visible Assistant Teacher');

        $this->actingAs($opUser)->get("/attendance/print/sheet?type=teacher&period=monthly&month={$month}&teacher_uid={$headTeacher->uid}")
            ->assertForbidden();

        $this->actingAs($opUser)->get("/attendance/print/pdf?type=teacher&period=monthly&month={$month}&teacher_uid={$headTeacher->uid}")
            ->assertForbidden();

        $this->actingAs($opUser)->get("/attendance/print/sheet?type=teacher&period=monthly&month={$month}&teacher_uid={$teacher->uid}")
            ->assertOk()
            ->assertSee('Visible Assistant Teacher');
    }
}
