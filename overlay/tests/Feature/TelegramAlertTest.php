<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Setting;
use App\Models\User;
use App\Services\Domain\PersonRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TelegramAlertTest extends TestCase
{
    use RefreshDatabase;

    private User $principal;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['management.settings', 'attendance.scan', 'attendance.view', 'students.view', 'teachers.manage'] as $perm) {
            Permission::findOrCreate($perm);
        }
        $pRole = Role::findOrCreate('principal');
        $pRole->syncPermissions(Permission::all());

        $this->principal = User::factory()->create(['is_active' => true]);
        $this->principal->assignRole('principal');

        Setting::put('school.name', 'Test Academy');
        Setting::put('telegram.bot_token', 'test-bot-token-123');
        Setting::put('telegram.principal_chat_id', '111222333');
        Setting::put('telegram.notice_chat_id', '-100999888777');
    }

    public function test_notice_publish_sends_to_school_notice_group_chat_id(): void
    {
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]]),
        ]);

        $this->actingAs($this->principal)->post(route('notices.store'), [
            'title' => 'Winter Vacation',
            'body' => 'School will remain closed next week.',
            'published_on' => today()->toDateString(),
            'send_telegram' => '1',
        ])->assertRedirect();

        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'bot' . 'test-bot-token-123/sendMessage')
                && $request['chat_id'] === '-100999888777'
                && str_contains($request['text'], 'Winter Vacation');
        });
    }

    public function test_teacher_and_student_checkin_and_daily_summary_send_to_principal_chat_id(): void
    {
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 2]]),
        ]);

        $year = AcademicYear::create([
            'name' => '2026',
            'starts_on' => '2026-01-01',
            'ends_on' => '2026-12-31',
            'is_current' => true,
        ]);
        $cls = SchoolClass::create(['name' => 'Class 6', 'numeric_level' => 6]);
        $sec = Section::create(['school_class_id' => $cls->id, 'name' => 'A']);

        $reg = new PersonRegistry();
        [, $teacher] = $reg->hireTeacher(
            ['name' => 'Kamal Uddin', 'email' => 'kamal@test.local', 'password' => 'Secret123!'],
            ['employee_no' => 'T-10', 'designation' => 'Assistant Teacher']
        );
        $s1 = $reg->admitStudent(
            ['name' => 'Present Student'],
            ['academic_year_id' => $year->id, 'section_id' => $sec->id, 'roll_no' => 1]
        );
        $reg->admitStudent(
            ['name' => 'Absent Student'],
            ['academic_year_id' => $year->id, 'section_id' => $sec->id, 'roll_no' => 2]
        );

        // Teacher sign-in triggers real-time Principal alert
        $this->actingAs($this->principal)->post(route('attendance.scan'), ['uid' => $teacher->uid])->assertRedirect();

        // Student check-in triggers real-time Principal alert
        $this->actingAs($this->principal)->post(route('attendance.scan'), ['uid' => $s1->uid])->assertRedirect();

        // Trigger end-of-day summary from Alert Board
        $this->actingAs($this->principal)->post(route('alerts.send_summary'), [
            'date' => today()->toDateString(),
        ])->assertRedirect();

        Http::assertSent(function ($request) {
            return $request['chat_id'] === '111222333'
                && str_contains($request['text'], 'Teacher Sign-In Alert')
                && str_contains($request['text'], 'Kamal Uddin');
        });

        Http::assertSent(function ($request) {
            return $request['chat_id'] === '111222333'
                && str_contains($request['text'], 'Student Attendance Alert')
                && str_contains($request['text'], 'Present Student');
        });

        Http::assertSent(function ($request) {
            return $request['chat_id'] === '111222333'
                && str_contains($request['text'], 'Daily Attendance Report')
                && str_contains($request['text'], 'Class 6 - A: 1/2 (50%)')
                && str_contains($request['text'], 'Absent Student');
        });
    }
}
