<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\System\BackupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class BackupSystemTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;
    private User $teacher;

    protected function setUp(): void
    {
        parent::setUp();

        Permission::findOrCreate('staff.manage');
        $saRole = Role::findOrCreate('super_admin');
        $saRole->syncPermissions(['staff.manage']);

        $tRole = Role::findOrCreate('teacher');

        $this->superAdmin = User::factory()->create(['name' => 'Super Admin', 'is_active' => true]);
        $this->superAdmin->assignRole($saRole);

        $this->teacher = User::factory()->create(['name' => 'Regular Teacher', 'is_active' => true]);
        $this->teacher->assignRole($tRole);
    }

    public function test_backup_system_auth_create_download_delete_and_artisan_command(): void
    {
        // Unauthorized teacher is blocked
        $this->actingAs($this->teacher)
            ->get(route('admin.backups.index'))
            ->assertForbidden();

        // Super Admin can view Backup Center & sees Backup shortcut on Dashboard
        $this->actingAs($this->superAdmin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Backup System');

        $this->actingAs($this->superAdmin)
            ->get(route('admin.backups.index'))
            ->assertOk()
            ->assertSee('System Backup Center');

        // Create database backup via UI
        $this->actingAs($this->superAdmin)
            ->post(route('admin.backups.store'), ['mode' => 'db'])
            ->assertRedirect()
            ->assertSessionHas('status');

        $svc = app(BackupService::class);
        $list = $svc->listBackups();
        $this->assertNotEmpty($list);
        $createdName = $list[0]['name'];

        // Download works cleanly
        $this->actingAs($this->superAdmin)
            ->get(route('admin.backups.download', $createdName))
            ->assertOk();

        // Path traversal is blocked with 404
        $this->actingAs($this->superAdmin)
            ->get(route('admin.backups.download', '..%2F..%2F.env'))
            ->assertNotFound();

        // Delete removes the backup file
        $this->actingAs($this->superAdmin)
            ->delete(route('admin.backups.destroy', $createdName))
            ->assertRedirect();
        $this->assertNull($svc->resolvePath($createdName));

        // Scheduled Artisan command works cleanly and we clean up the generated test file
        $beforeNames = array_column($svc->listBackups(), 'name');
        $exit = Artisan::call('backup:database', ['--mode' => 'db']);
        $this->assertSame(0, $exit);

        foreach ($svc->listBackups() as $b) {
            if (! in_array($b['name'], $beforeNames, true)) {
                $svc->deleteBackup($b['name']);
            }
        }
    }
}
