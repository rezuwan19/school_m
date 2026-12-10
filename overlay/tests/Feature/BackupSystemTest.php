<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Services\System\BackupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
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

    public function test_full_backup_auto_replaces_previous_downloads_and_restores_exact_db_and_files(): void
    {
        // Unauthorized teacher blocked
        $this->actingAs($this->teacher)
            ->get(route('admin.backups.index'))
            ->assertForbidden();

        $svc = app(BackupService::class);
        foreach ($svc->listBackups() as $old) {
            $svc->deleteBackup($old['name']);
        }

        // Seed a DB setting + a private uploaded file
        Setting::put('school.name', 'Original School Name');
        $testFileRel = 'backup-test/sample_photo.txt';
        $testFilePath = storage_path('app/private/' . $testFileRel);
        if (! is_dir(dirname($testFilePath))) {
            mkdir(dirname($testFilePath), 0755, true);
        }
        file_put_contents($testFilePath, 'PHOTO_BYTES_12345');

        try {
            // 1) Create first backup on server
            $first = $svc->createBackup('full');
            $this->assertCount(1, $svc->listBackups());

            // 2) Create & download second backup -> auto-deletes first backup, keeps only latest 1 on server
            sleep(1);
            $downloadResp = $this->actingAs($this->superAdmin)
                ->post(route('admin.backups.store'), ['mode' => 'full', 'download_now' => '1']);
            $downloadResp->assertOk();

            $afterList = $svc->listBackups();
            $this->assertCount(1, $afterList);
            $latestName = $afterList[0]['name'];
            $this->assertNotSame($first['name'], $latestName);
            $latestPath = $svc->resolvePath($latestName);
            $this->assertNotNull($latestPath);

            // 3) Copy backup ZIP to temp path, then simulate disaster (corrupt DB setting + delete uploaded file)
            $tmpZip = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'test_restore_' . uniqid() . '.zip';
            copy($latestPath, $tmpZip);

            Setting::put('school.name', 'CORRUPTED_NAME');
            @unlink($testFilePath);
            $this->assertSame('CORRUPTED_NAME', Setting::get('school.name'));
            $this->assertFileDoesNotExist($testFilePath);

            // 4) Upload backup ZIP via Restore endpoint -> exact DB & file state come back!
            $uploaded = new UploadedFile($tmpZip, 'school_backup_full.zip', 'application/zip', null, true);
            $this->actingAs($this->superAdmin)
                ->post(route('admin.backups.restore'), [
                    'backup_zip' => $uploaded,
                    'confirm_restore' => '1',
                ])
                ->assertRedirect()
                ->assertSessionHas('status');

            $this->assertSame('Original School Name', Setting::get('school.name'));
            $this->assertFileExists($testFilePath);
            $this->assertSame('PHOTO_BYTES_12345', file_get_contents($testFilePath));

            @unlink($tmpZip);
        } finally {
            @unlink($testFilePath);
            @rmdir(dirname($testFilePath));
            foreach ($svc->listBackups() as $b) {
                $svc->deleteBackup($b['name']);
            }
        }
    }
}
