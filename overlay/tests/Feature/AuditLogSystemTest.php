<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\User;
use App\Services\Domain\PersonRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AuditLogSystemTest extends TestCase
{
    use RefreshDatabase;

    private User $seniorSuperAdmin;
    private User $juniorSuperAdmin;
    private User $principal;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['staff.manage', 'management.settings', 'attendance.view'] as $perm) {
            Permission::findOrCreate($perm);
        }

        $saRole = Role::findOrCreate('super_admin');
        $saRole->syncPermissions(Permission::all());

        $pRole = Role::findOrCreate('principal');
        $pRole->syncPermissions(['attendance.view']);

        $this->seniorSuperAdmin = User::factory()->create([
            'name' => 'Senior Super Admin',
            'email' => 'senior@school.test',
            'is_active' => true,
        ]);
        $this->seniorSuperAdmin->assignRole('super_admin');

        $this->juniorSuperAdmin = User::factory()->create([
            'name' => 'Junior Super Admin',
            'email' => 'junior@school.test',
            'is_active' => true,
        ]);
        $this->juniorSuperAdmin->assignRole('super_admin');

        $this->principal = User::factory()->create([
            'name' => 'School Principal',
            'email' => 'principal@school.test',
            'is_active' => true,
        ]);
        $this->principal->assignRole('principal');
    }

    public function test_distinguishes_multiple_super_admins_redacts_secrets_and_captures_diffs_without_duplicates(): void
    {
        Setting::put('school.name', 'Old School Name');

        // 1. Senior Super Admin updates settings including a secret bot token
        $this->actingAs($this->seniorSuperAdmin)->post(route('settings.update'), [
            'school_name' => 'Updated Model High School',
            'attendance_start_time' => '09:00',
            'telegram_bot_token' => '123456:SECRET-BOT-TOKEN',
        ])->assertRedirect();

        $settingsLogs = AuditLog::where('event', 'settings.updated')->get();
        $this->assertCount(1, $settingsLogs, 'Controller log should not be duplicated by middleware');

        $sLog = $settingsLogs->first();
        $this->assertSame($this->seniorSuperAdmin->id, $sLog->user_id);
        $this->assertSame('Senior Super Admin', $sLog->actor_name);
        $this->assertSame('senior@school.test', $sLog->actor_email);
        $this->assertSame('super_admin', $sLog->actor_roles);
        $this->assertSame('Old School Name', $sLog->old_values['school.name'] ?? null);
        $this->assertSame('Updated Model High School', $sLog->new_values['school.name'] ?? null);
        $this->assertSame('[REDACTED]', $sLog->new_values['telegram.bot_token'] ?? null);

        // 2. Junior Super Admin edits an attendance record + adds a custom holiday (via fallback middleware)
        [, $teacher] = (new PersonRegistry())->hireTeacher(
            ['name' => 'Audit Teacher', 'email' => 'audit.t@school.test', 'password' => 'Secret123!'],
            ['employee_no' => 'T-901']
        );

        $att = Attendance::create([
            'person_type' => 'teacher',
            'person_id' => $teacher->id,
            'attendance_date' => '2026-12-06',
            'check_in_at' => '2026-12-06 09:45:00',
            'status' => 'late',
            'source' => 'scan',
        ]);

        $this->actingAs($this->juniorSuperAdmin)->put(route('attendance.records.update', $att->id), [
            'status' => 'auto',
            'check_in_time' => '08:40',
        ])->assertRedirect();

        $attLog = AuditLog::where('event', 'attendance.updated')->latest('id')->first();
        $this->assertNotNull($attLog);
        $this->assertSame($this->juniorSuperAdmin->id, $attLog->user_id);
        $this->assertSame('Junior Super Admin', $attLog->actor_name);
        $this->assertSame('junior@school.test', $attLog->actor_email);
        $this->assertSame('late', $attLog->old_values['status'] ?? null);
        $this->assertSame('present', $attLog->new_values['status'] ?? null);

        // Fallback middleware captures holiday creation where controller has no explicit AuditLog::record
        $this->actingAs($this->juniorSuperAdmin)->post(route('attendance.holidays.store'), [
            'holiday_date' => '2026-12-16',
            'title' => 'Victory Day Special',
        ])->assertRedirect();

        $mwLog = AuditLog::where('event', 'attendance.holidays.store')->first();
        $this->assertNotNull($mwLog);
        $this->assertSame($this->juniorSuperAdmin->id, $mwLog->user_id);
        $this->assertSame('Junior Super Admin', $mwLog->actor_name);
        $this->assertSame('Victory Day Special', $mwLog->new_values['title'] ?? null);
    }

    public function test_audit_logs_are_immutable_and_cannot_be_updated_or_deleted(): void
    {
        $log = AuditLog::record(
            'access.super_admin_created',
            $this->juniorSuperAdmin,
            null,
            ['email' => 'junior@school.test', 'password' => 'SuperSecret99!'],
            $this->seniorSuperAdmin->id
        );

        // Password automatically redacted
        $this->assertSame('[REDACTED]', $log->new_values['password']);

        // Attempt to tamper (update) fails
        $updated = $log->update(['event' => 'wiped.event']);
        $this->assertFalse($updated);
        $this->assertSame('access.super_admin_created', $log->fresh()->event);

        // Attempt to delete fails
        $deleted = $log->delete();
        $this->assertFalse($deleted);
        $this->assertDatabaseHas('audit_logs', ['id' => $log->id]);
    }

    public function test_audit_log_viewer_enforces_permissions_filters_by_super_admin_and_exports_csv(): void
    {
        AuditLog::record('settings.updated', null, ['a' => '1'], ['a' => '2'], $this->seniorSuperAdmin->id, '10.0.0.1', 'Senior action');
        AuditLog::record('notice.deleted', null, ['title' => 'Exam Notice'], null, $this->juniorSuperAdmin->id, '10.0.0.2', 'Junior deleted notice');

        // Principal without staff.manage cannot access /audit-logs
        $this->actingAs($this->principal)->get(route('audit_logs.index'))->assertForbidden();

        // Senior Super Admin sees both entries
        $resAll = $this->actingAs($this->seniorSuperAdmin)->get(route('audit_logs.index'));
        $resAll->assertOk()
            ->assertSee('Senior action')
            ->assertSee('Junior deleted notice')
            ->assertSee('junior@school.test');

        // Filter specifically by Junior Super Admin
        $resJunior = $this->actingAs($this->seniorSuperAdmin)->get(route('audit_logs.index', [
            'user_id' => $this->juniorSuperAdmin->id,
        ]));
        $resJunior->assertOk()
            ->assertSee('Junior deleted notice')
            ->assertDontSee('Senior action');

        // Export CSV works cleanly
        $csvRes = $this->actingAs($this->seniorSuperAdmin)->get(route('audit_logs.index', [
            'user_id' => $this->juniorSuperAdmin->id,
            'export' => 'csv',
        ]));
        $csvRes->assertOk();
        $csvContent = $csvRes->streamedContent();
        $this->assertStringContainsString('junior@school.test', $csvContent);
        $this->assertStringContainsString('notice.deleted', $csvContent);
        $this->assertStringNotContainsString('Senior action', $csvContent);
    }
}
