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
}
