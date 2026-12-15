<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Setting;
use App\Models\User;
use App\Services\Domain\PersonRegistry;
use App\Services\Telegram\TelegramAlertService;
use Database\Seeders\BdClassesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SearchAndTelegramVariationsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(BdClassesSeeder::class);

        foreach (['students.view', 'teachers.manage', 'scan.use'] as $perm) {
            Permission::findOrCreate($perm);
        }

        $saRole = Role::findOrCreate('super_admin');
        $saRole->syncPermissions(Permission::all());

        $this->admin = User::factory()->create(['name' => 'Super Admin', 'is_active' => true]);
        $this->admin->assignRole($saRole);
    }

    public function test_universal_search_and_staff_directory_search_work_for_teachers_and_students(): void
    {
        $year = AcademicYear::create([
            'name' => '2026',
            'starts_on' => '2026-01-01',
            'ends_on' => '2026-12-31',
            'is_current' => true,
        ]);
        $class = SchoolClass::firstOrFail();
        $section = Section::firstOrCreate(['school_class_id' => $class->id, 'name' => 'A']);

        $reg = new PersonRegistry();
        $reg->hireTeacher(
            ['name' => 'Bidhan Chandra Roy', 'email' => 'bidhan@school.test', 'password' => 'Secret123!'],
            ['employee_no' => 'EMP-77', 'designation' => 'Assistant Teacher', 'phone' => '01711223344']
        );
        $reg->admitStudent(
            ['name' => 'Mahmudul Hasan', 'guardian_phone' => '01899887766'],
            ['academic_year_id' => $year->id, 'section_id' => $section->id, 'roll_no' => 1]
        );

        // Universal search: Teachers only
        $this->actingAs($this->admin)
            ->get(route('search.index', ['q' => 'Bidhan', 'scope' => 'teachers']))
            ->assertOk()
            ->assertSee('Bidhan Chandra Roy')
            ->assertSee('EMP-77')
            ->assertDontSee('Mahmudul Hasan');

        // Universal search: Students only
        $this->actingAs($this->admin)
            ->get(route('search.index', ['q' => 'Mahmudul', 'scope' => 'students']))
            ->assertOk()
            ->assertSee('Mahmudul Hasan')
            ->assertDontSee('Bidhan Chandra Roy');

        // Universal search: All
        $this->actingAs($this->admin)
            ->get(route('search.index', ['q' => '01711223344', 'scope' => 'all']))
            ->assertOk()
            ->assertSee('Bidhan Chandra Roy');

        // Staff Directory search
        $this->actingAs($this->admin)
            ->get(route('teachers.index', ['q' => 'EMP-77']))
            ->assertOk()
            ->assertSee('Bidhan Chandra Roy');
    }

    public function test_telegram_variations_control_realtime_and_daily_summary_scopes(): void
    {
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]], 200),
        ]);

        Setting::put('telegram.bot_token', 'fake-bot-token');
        Setting::put('telegram.principal_chat_id', '123456789');

        // Save preferences via Alert Board controller
        $this->actingAs($this->admin)
            ->post(route('alerts.preferences'), [
                'realtime_scope' => 'teacher',
                'summary_scope' => 'student',
            ])
            ->assertRedirect();

        $this->assertSame('teacher', Setting::get('telegram.realtime_scope'));
        $this->assertSame('student', Setting::get('telegram.summary_scope'));

        $svc = app(TelegramAlertService::class);

        // Real-time scope = teacher -> student event skipped, teacher event sent
        $svc->notifyAttendanceEvent('student', 'Student One', 'S000001', 'Class 6', 'check_in', 'present', '08:55 AM');
        Http::assertNothingSent();

        $svc->notifyAttendanceEvent('teacher', 'Teacher One', 'T000001', 'Teacher', 'check_in', 'present', '08:50 AM');
        Http::assertSentCount(1);

        // Real-time scope = student -> teacher event skipped, student event sent
        Setting::put('telegram.realtime_scope', 'student');
        $svc->notifyAttendanceEvent('teacher', 'Teacher One', 'T000001', 'Teacher', 'check_out', 'present', '04:05 PM');
        Http::assertSentCount(1);

        $svc->notifyAttendanceEvent('student', 'Student One', 'S000001', 'Class 6', 'check_out', 'present', '04:00 PM');
        Http::assertSentCount(2);

        // Daily summary scope variations
        $teacherOnly = $svc->buildDailySummary('2026-12-09', 'teacher')['text'];
        $this->assertStringContainsString('Teachers Present', $teacherOnly);
        $this->assertStringNotContainsString('Students:', $teacherOnly);

        $studentOnly = $svc->buildDailySummary('2026-12-09', 'student')['text'];
        $this->assertStringContainsString('Students:', $studentOnly);
        $this->assertStringNotContainsString('Teachers Present', $studentOnly);

        $both = $svc->buildDailySummary('2026-12-09', 'both')['text'];
        $this->assertStringContainsString('Students:', $both);
        $this->assertStringContainsString('Teachers Present', $both);

        // Alert Board renders with scope selector cleanly
        $this->actingAs($this->admin)
            ->get(route('alerts.index', ['scope' => 'teacher']))
            ->assertOk()
            ->assertSee('Telegram Attendance Scope (Teachers / Students / Both)')
            ->assertSee('Teachers &amp; Staff Only', false);
    }

    public function test_dedicated_attendance_scanner_is_exempt_from_attendance_while_peon_with_scanner_permission_keeps_attendance(): void
    {
        Permission::findOrCreate('attendance.scan');
        $scannerRole = Role::findOrCreate('attendance_scanner');
        $scannerRole->givePermissionTo('attendance.scan');
        $peonRole = Role::findOrCreate('peon');

        $reg = new PersonRegistry();

        // 1) Even if an attendance_scanner account has a teachers row, it must NEVER be tracked for attendance
        [$scannerUser, $scannerTeacher] = $reg->hireTeacher(
            ['name' => 'Gate Kiosk PC', 'email' => 'kiosk@school.test', 'password' => 'Secret123!'],
            ['employee_no' => 'KIOSK-01', 'designation' => 'Attendance Scanner']
        );
        $scannerUser->syncRoles([$scannerRole]);

        // 2) Peon granted direct attendance.scan permission keeps normal attendance + gets scanner access
        [$peonUser, $peonTeacher] = $reg->hireTeacher(
            ['name' => 'Karim Peon', 'email' => 'peon@school.test', 'password' => 'Secret123!'],
            ['employee_no' => 'PEON-01', 'designation' => 'Peon']
        );
        $peonUser->syncRoles([$peonRole]);
        $peonUser->givePermissionTo('attendance.scan');

        // Finalizer marks Peon absent (after cutoff), but NEVER creates an absent record for Gate Kiosk PC
        $processor = app(\App\Services\Biometric\BiometricAttendanceProcessor::class);
        $counts = $processor->finalizeDaily('2026-12-09', \Carbon\CarbonImmutable::parse('2026-12-09 15:00:00', 'Asia/Dhaka'));
        $this->assertSame(1, $counts['absent']);

        $this->assertDatabaseMissing('attendances', [
            'person_type' => 'teacher',
            'person_id' => $scannerTeacher->id,
        ]);
        $this->assertDatabaseHas('attendances', [
            'person_type' => 'teacher',
            'person_id' => $peonTeacher->id,
            'status' => 'absent',
        ]);

        // Scanning Gate Kiosk PC UID is safely rejected as attendance-exempt
        $scanSvc = app(\App\Services\Attendance\AttendanceService::class);
        $res = $scanSvc->scan($scannerTeacher->uid);
        $this->assertFalse($res['ok']);
        $this->assertStringContainsString('not required', $res['message']);

        // Peon with attendance.scan permission can open the scanner kiosk page
        $this->actingAs($peonUser)
            ->get(route('attendance.kiosk'))
            ->assertOk();
    }

    public function test_dashboard_clickable_cards_monthly_teacher_attendance_and_profile_date_history(): void
    {
        foreach (['fees.invoice', 'fees.collect', 'attendance.view', 'attendance.scan'] as $perm) {
            Permission::findOrCreate($perm);
        }
        $this->admin->roles()->first()->syncPermissions(Permission::all());

        $reg = new PersonRegistry();
        [$tUser, $teacher] = $reg->hireTeacher(
            ['name' => 'Sirajul Islam', 'email' => 'sirajul@school.test', 'password' => 'Secret123!'],
            ['employee_no' => 'EMP-HIST-01', 'designation' => 'Assistant Teacher']
        );
        $teacherRole = Role::findOrCreate('teacher');
        $tUser->syncRoles([$teacherRole]);

        \App\Models\Attendance::query()->create([
            'person_type' => 'teacher',
            'person_id' => $teacher->id,
            'attendance_date' => today()->toDateString(),
            'check_in_at' => today()->toDateString() . ' 08:45:00',
            'check_out_at' => today()->toDateString() . ' 16:10:00',
            'status' => 'present',
            'source' => 'scan',
        ]);

        // Dashboard renders clickable fee & attendance drill-down cards
        $this->actingAs($this->admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee(route('fees.dues'), false)
            ->assertSee(route('attendance.teachers.monthly'), false)
            ->assertSee('View details', false);

        // Monthly Teacher Attendance page works for admin and blocks regular teacher
        $this->actingAs($tUser)
            ->get(route('attendance.teachers.monthly'))
            ->assertForbidden();

        $this->actingAs($this->admin)
            ->get(route('attendance.teachers.monthly', ['month' => today()->format('Y-m')]))
            ->assertOk()
            ->assertSee('Sirajul Islam')
            ->assertSee('View Dates');

        // Teacher profile shows date-by-date monthly attendance history
        $this->actingAs($this->admin)
            ->get(route('teachers.show', $teacher->uid) . '?att_month=' . today()->format('Y-m'))
            ->assertOk()
            ->assertSee('Monthly Attendance History')
            ->assertSee(today()->toDateString());
    }

    public function test_saturday_half_day_closing_time_and_personal_teacher_telegram_notifications(): void
    {
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 99]], 200),
        ]);

        Setting::put('telegram.bot_token', 'fake-bot-token');
        Setting::put('telegram.principal_chat_id', '');
        Setting::put('attendance.teacher_start_time', '08:45');
        Setting::put('attendance.late_after_minutes', '0');
        Setting::put('attendance.end_time', '16:00');
        Setting::put('attendance.early_leave_minutes', '15');
        Setting::put('attendance.half_day_weekday', 'sat');
        Setting::put('attendance.half_day_end_time', '13:00');
        Setting::put('attendance.checkout_min_minutes', '20');

        $reg = new PersonRegistry();
        [$tUser, $teacher] = $reg->hireTeacher(
            ['name' => 'Alamgir Teacher', 'email' => 'alamgir.tg@school.test', 'password' => 'Secret123!'],
            ['employee_no' => 'EMP-TG-01', 'designation' => 'Assistant Teacher', 'telegram_chat_id' => '998877665']
        );

        $svc = app(\App\Services\Attendance\AttendanceService::class);
        $tz = new \DateTimeZone('Asia/Dhaka');

        // Saturday 2026-12-12: IN at 08:40 (Present), OUT at 13:05 (NOT early leave on Saturday half-day!)
        $svc->scan($teacher->uid, null, new \DateTimeImmutable('2026-12-12 08:40:00', $tz));
        $svc->scan($teacher->uid, null, new \DateTimeImmutable('2026-12-12 13:05:00', $tz));

        $satAtt = \App\Models\Attendance::query()
            ->where('person_type', 'teacher')
            ->where('person_id', $teacher->id)
            ->whereDate('attendance_date', '2026-12-12')
            ->firstOrFail();

        $this->assertSame('present', $satAtt->status);
        $this->assertFalse($satAtt->is_early_leave);
        $this->assertSame(0, $satAtt->early_leave_minutes);

        // Personal Telegram Check-In and Check-Out messages both sent to teacher's own chat ID
        Http::assertSentCount(2);
        Http::assertSent(fn ($req) => ($req['chat_id'] ?? '') === '998877665' && str_contains((string) ($req['text'] ?? ''), 'Check-In Confirmed'));
        Http::assertSent(fn ($req) => ($req['chat_id'] ?? '') === '998877665' && str_contains((string) ($req['text'] ?? ''), 'Check-Out Confirmed'));

        // Sunday 2026-12-13 (regular 16:00 day): OUT at 13:05 MUST trigger early leave!
        $svc->scan($teacher->uid, null, new \DateTimeImmutable('2026-12-13 08:50:00', $tz)); // Late after 08:45
        $svc->scan($teacher->uid, null, new \DateTimeImmutable('2026-12-13 13:05:00', $tz));

        $sunAtt = \App\Models\Attendance::query()
            ->where('person_type', 'teacher')
            ->where('person_id', $teacher->id)
            ->whereDate('attendance_date', '2026-12-13')
            ->firstOrFail();

        $this->assertSame('late', $sunAtt->status);
        $this->assertTrue($sunAtt->is_early_leave);
        $this->assertGreaterThan(100, $sunAtt->early_leave_minutes);
    }
}
