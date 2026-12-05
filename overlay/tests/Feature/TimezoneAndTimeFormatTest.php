<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Setting;
use App\Models\User;
use App\Services\Attendance\AttendanceService;
use App\Services\Domain\PersonRegistry;
use App\Support\SchoolTime;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TimezoneAndTimeFormatTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_timezone_is_asia_dhaka_plus_6_and_12h_am_pm_formatting(): void
    {
        $this->assertSame('Asia/Dhaka', SchoolTime::timezone());
        $this->assertSame('Asia/Dhaka', config('app.timezone'));
        $this->assertSame('Asia/Dhaka', date_default_timezone_get());
        $this->assertSame('+06:00', now()->format('P'));

        $this->assertTrue(SchoolTime::is12Hour());
        $this->assertSame('08:05 AM', SchoolTime::fmt('08:05'));
        $this->assertSame('12:00 PM', SchoolTime::fmt('12:00'));
        $this->assertSame('01:45 PM', SchoolTime::fmt('13:45'));
        $this->assertSame('12:15 AM', SchoolTime::fmt('00:15'));

        $this->assertSame('13:45', SchoolTime::to24h('01:45 PM'));
        $this->assertSame('08:05', SchoolTime::to24h('8:05 a.m.'));
    }

    public function test_settings_accepts_timezone_and_12h_am_pm_times_and_attendance_displays_am_pm(): void
    {
        Permission::findOrCreate('management.settings');
        Permission::findOrCreate('attendance.scan');
        $role = Role::findOrCreate('principal');
        $role->syncPermissions(['management.settings', 'attendance.scan']);

        $principal = User::factory()->create(['is_active' => true]);
        $principal->assignRole('principal');

        $this->actingAs($principal)->post(route('settings.update'), [
            'school_name' => 'Dhaka Model School',
            'school_timezone' => 'Asia/Dhaka',
            'school_time_format' => '12h',
            'attendance_start_time' => '08:15 AM',
            'attendance_checkout_after' => '01:30 PM',
        ])->assertRedirect();

        $this->assertSame('Asia/Dhaka', Setting::get('school.timezone'));
        $this->assertSame('12h', Setting::get('school.time_format'));
        $this->assertSame('08:15', Setting::get('attendance.start_time'));
        $this->assertSame('13:30', Setting::get('attendance.checkout_after'));

        $year = AcademicYear::create([
            'name' => '2026',
            'starts_on' => '2026-01-01',
            'ends_on' => '2026-12-31',
            'is_current' => true,
        ]);
        $cls = SchoolClass::create(['name' => 'Class 6', 'numeric_level' => 6]);
        $sec = Section::create(['school_class_id' => $cls->id, 'name' => 'A']);

        $student = (new PersonRegistry())->admitStudent(
            ['name' => 'Tanvir Ahmed'],
            ['academic_year_id' => $year->id, 'section_id' => $sec->id, 'roll_no' => 1]
        );

        $svc = new AttendanceService();
        $tz = new DateTimeZone('Asia/Dhaka');

        $inRes = $svc->scan($student->uid, $principal->id, new DateTimeImmutable('2026-12-05 08:10:00', $tz));
        $this->assertSame('08:10 AM', $inRes['time']);
        $this->assertStringContainsString('Present 08:10 AM', $inRes['message']);

        $outRes = $svc->scan($student->uid, $principal->id, new DateTimeImmutable('2026-12-05 13:45:00', $tz));
        $this->assertSame('01:45 PM', $outRes['time']);
        $this->assertStringContainsString('Check-out 01:45 PM', $outRes['message']);
    }
}
