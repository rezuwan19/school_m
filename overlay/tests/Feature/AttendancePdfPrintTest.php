<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\Enrollment;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use App\Support\AttendanceReportPdf;
use Database\Seeders\CoreAccessSeeder;
use Database\Seeders\PermissionsSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class AttendancePdfPrintTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolesSeeder::class, PermissionsSeeder::class, CoreAccessSeeder::class]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_principal_and_headmaster_can_print_daily_and_monthly_pdfs_while_computer_operator_is_denied_by_default(): void
    {
        $principal = User::factory()->create(['name' => 'Principal Admin', 'is_active' => true]);
        $principal->assignRole('principal');

        $headUser = User::factory()->create(['name' => 'Headmaster Sir', 'is_active' => true]);
        $headUser->assignRole('head_teacher');
        $headTeacher = Teacher::create([
            'user_id' => $headUser->id,
            'uid' => 'T0000101',
            'employee_no' => 'EMP-101',
            'designation' => 'Headmaster',
            'status' => 'active',
        ]);

        $tUser = User::factory()->create(['name' => 'Rahim Teacher', 'is_active' => true]);
        $tUser->assignRole('teacher');
        $teacher = Teacher::create([
            'user_id' => $tUser->id,
            'uid' => 'T0000102',
            'employee_no' => 'EMP-102',
            'designation' => 'Assistant Teacher',
            'status' => 'active',
        ]);

        $opUser = User::factory()->create(['name' => 'Karim Operator', 'is_active' => true]);
        $opUser->assignRole('computer_operator');
        $opStaff = Teacher::create([
            'user_id' => $opUser->id,
            'uid' => 'T0000103',
            'employee_no' => 'EMP-103',
            'designation' => 'Computer Operator',
            'staff_category' => 'staff',
            'status' => 'active',
        ]);

        $year = AcademicYear::create([
            'name' => '2026',
            'starts_on' => '2026-01-01',
            'ends_on' => '2026-12-31',
            'is_current' => true,
        ]);
        $cls = SchoolClass::create(['name' => 'Class 6', 'numeric_level' => 6]);
        $sec = Section::create(['school_class_id' => $cls->id, 'name' => 'A', 'class_teacher_id' => $teacher->id]);
        $student = Student::create(['uid' => 'S0000201', 'name' => 'Amina Student', 'status' => 'active']);
        Enrollment::create([
            'student_id' => $student->id,
            'academic_year_id' => $year->id,
            'section_id' => $sec->id,
            'roll_no' => 1,
        ]);

        $date = today()->toDateString();
        $month = today()->format('Y-m');

        Attendance::create([
            'person_type' => 'teacher',
            'person_id' => $teacher->id,
            'attendance_date' => $date,
            'status' => 'present',
            'check_in_at' => $date . ' 08:40:00',
            'check_out_at' => $date . ' 16:05:00',
            'source' => 'barcode',
        ]);
        Attendance::create([
            'person_type' => 'student',
            'person_id' => $student->id,
            'attendance_date' => $date,
            'status' => 'present',
            'check_in_at' => $date . ' 08:55:00',
            'source' => 'barcode',
        ]);

        // 1. Computer Operator & Regular Teacher are DENIED by default
        $this->actingAs($opUser)->get('/attendance/print')->assertForbidden();
        $this->actingAs($opUser)->get("/attendance/print/pdf?type=teacher&period=daily&date={$date}")->assertForbidden();
        $this->actingAs($tUser)->get('/attendance/print')->assertForbidden();

        // 2. Principal can access print center and export all 4 PDFs + individual teacher PDF
        $this->actingAs($principal)->get('/attendance/print')
            ->assertOk()
            ->assertSee('Attendance PDF Print Center');

        $tDaily = $this->actingAs($principal)->get("/attendance/print/pdf?type=teacher&period=daily&date={$date}");
        $tDaily->assertOk();
        $tDaily->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-1.4', $tDaily->getContent());
        $this->assertStringContainsString('Rahim Teacher', $tDaily->getContent());

        $tMonthly = $this->actingAs($principal)->get("/attendance/print/pdf?type=teacher&period=monthly&month={$month}&download=1");
        $tMonthly->assertOk();
        $tMonthly->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('attachment; filename="Teacher-Attendance-Monthly-', (string) $tMonthly->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF-1.4', $tMonthly->getContent());

        $tSingle = $this->actingAs($principal)->get("/attendance/print/pdf?type=teacher&period=monthly&month={$month}&teacher_uid={$teacher->uid}");
        $tSingle->assertOk();
        $this->assertStringContainsString('INDIVIDUAL TEACHER MONTHLY ATTENDANCE SHEET', $tSingle->getContent());

        $sDaily = $this->actingAs($principal)->get("/attendance/print/pdf?type=student&period=daily&date={$date}&section_id={$sec->id}");
        $sDaily->assertOk();
        $this->assertStringStartsWith('%PDF-1.4', $sDaily->getContent());
        $this->assertStringContainsString('Amina Student', $sDaily->getContent());

        $sMonthly = $this->actingAs($principal)->get("/attendance/print/pdf?type=student&period=monthly&month={$month}&section_id={$sec->id}");
        $sMonthly->assertOk();
        $this->assertStringStartsWith('%PDF-1.4', $sMonthly->getContent());
        $this->assertStringContainsString('MONTHLY STUDENT ATTENDANCE SUMMARY', $sMonthly->getContent());

        // 3. Headmaster can also print Teacher & Student Daily/Monthly PDFs (but not Headmaster's own individual sheet)
        $this->actingAs($headUser)->get('/attendance/print')->assertOk();
        $this->actingAs($headUser)->get("/attendance/print/pdf?type=teacher&period=daily&date={$date}")->assertOk();
        $this->actingAs($headUser)->get("/attendance/print/pdf?type=student&period=monthly&month={$month}")->assertOk();
        $this->actingAs($headUser)->get("/attendance/print/pdf?type=teacher&period=monthly&month={$month}&teacher_uid={$headTeacher->uid}")->assertForbidden();

        // 4. Headmaster delegates attendance.print access to Computer Operator
        $this->actingAs($headUser)
            ->post("/teachers/{$opStaff->uid}/attendance-print-access", ['allow_attendance_print' => 1])
            ->assertRedirect();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $opUser->refresh();

        $this->actingAs($opUser)->get('/attendance/print')->assertOk();
        $opPdf = $this->actingAs($opUser)->get("/attendance/print/pdf?type=student&period=daily&date={$date}");
        $opPdf->assertOk();
        $opPdf->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-1.4', $opPdf->getContent());

        // 5. Revoking access blocks Computer Operator again
        $this->actingAs($principal)
            ->post("/teachers/{$opStaff->uid}/attendance-print-access", ['allow_attendance_print' => 0])
            ->assertRedirect();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $opUser->refresh();
        $this->actingAs($opUser)->get('/attendance/print')->assertForbidden();
    }

    public function test_attendance_report_pdf_paginates_cleanly_for_large_tables(): void
    {
        $rows = [];
        for ($i = 1; $i <= 65; $i++) {
            $rows[] = [(string) $i, sprintf('S%07d', $i), "Student Number {$i}", 'Present', '08:50 AM', '04:05 PM'];
        }

        $pdf = AttendanceReportPdf::render([
            'school_name' => 'Demo School',
            'title' => 'DAILY STUDENT ATTENDANCE REPORT',
            'subtitle' => 'Date: 24 Dec 2026',
            'generated_at' => '24 Dec 2026, 02:30 PM',
            'generated_by' => 'Principal',
            'summary_items' => ['Total: 65', 'Present: 65'],
            'sections' => [[
                'heading' => 'Class 6 - A',
                'columns' => [
                    ['label' => 'Roll', 'width' => 40, 'align' => 'right'],
                    ['label' => 'ID', 'width' => 75],
                    ['label' => 'Name', 'width' => 200],
                    ['label' => 'Status', 'width' => 70],
                    ['label' => 'In', 'width' => 70, 'align' => 'right'],
                    ['label' => 'Out', 'width' => 70, 'align' => 'right'],
                ],
                'rows' => $rows,
            ]],
        ]);

        $this->assertStringStartsWith('%PDF-1.4', $pdf);
        $this->assertStringContainsString('Page 1 of 2', $pdf);
        $this->assertStringContainsString('Page 2 of 2', $pdf);
    }
}
