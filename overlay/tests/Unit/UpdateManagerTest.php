<?php

namespace Tests\Unit;

use App\Services\Updates\UpdateException;
use App\Services\Updates\UpdateManager;
use PHPUnit\Framework\TestCase;
use ZipArchive;

class UpdateManagerTest extends TestCase
{
    private string $tmp;
    private string $base;
    private string $storage;

    protected function setUp(): void
    {
        $this->tmp = sys_get_temp_dir() . '/upd-' . bin2hex(random_bytes(4));
        $this->base = $this->tmp . '/app';
        $this->storage = $this->tmp . '/storage';
        mkdir($this->base . '/app', 0775, true);
        mkdir($this->storage, 0775, true);
        file_put_contents($this->base . '/VERSION', "0.1.0\n");
        file_put_contents($this->base . '/app/Hello.php', "<?php // v1\n");
        file_put_contents($this->base . '/.env', 'SECRET=1');
    }

    protected function tearDown(): void
    {
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->tmp, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $f) {
            $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
        }
        rmdir($this->tmp);
    }

    private function mgr(?\Closure $has = null): UpdateManager
    {
        return new UpdateManager($this->base, $this->storage, $has ?? fn ($p) => $p === 'present/pkg');
    }

    /** @param array<string, string> $files */
    private function zip(array $files, array $manifest = [], ?array $declared = null): string
    {
        $zip = $this->tmp . '/pkg-' . bin2hex(random_bytes(3)) . '.zip';
        $files += ['VERSION' => ($manifest['version'] ?? '0.2.0') . "\n"];
        $m = array_merge(['name' => 'demo', 'version' => '0.2.0', 'files' => []], $manifest);
        $m['files'] = $declared ?? array_map(fn ($c) => hash('sha256', $c), $files);
        $z = new ZipArchive();
        $z->open($zip, ZipArchive::CREATE);
        $z->addFromString('update.json', json_encode($m));
        foreach ($files as $p => $c) {
            $z->addFromString($p, $c);
        }
        $z->close();

        return $zip;
    }

    private function rejects(string $zip, string $needle): void
    {
        try {
            $this->mgr()->apply($zip);
        } catch (UpdateException $e) {
            $this->assertStringContainsString($needle, $e->getMessage());

            return;
        }
        $this->fail("expected rejection containing: $needle");
    }

    public function test_valid_update_applies_files_and_version(): void
    {
        $zip = $this->zip(['app/Hello.php' => "<?php // v2\n", 'app/New/Feature.php' => "<?php // new\n", 'resources/views/x.blade.php' => 'hi']);
        $r = $this->mgr()->apply($zip);
        $this->assertSame('0.1.0', $r['from']);
        $this->assertSame('0.2.0', $r['to']);
        $this->assertSame("<?php // v2\n", file_get_contents($this->base . '/app/Hello.php'));
        $this->assertFileExists($this->base . '/app/New/Feature.php');
        $this->assertSame('0.2.0', $this->mgr()->currentVersion());
        $this->assertSame('SECRET=1', file_get_contents($this->base . '/.env'));   // .env অক্ষত
        $this->assertCount(1, $this->mgr()->backups());
        $this->assertSame('update', $this->mgr()->history()[0]['action']);
    }

    public function test_restore_returns_exact_previous_state(): void
    {
        $this->mgr()->apply($this->zip(['app/Hello.php' => "<?php // v2\n", 'app/New/Feature.php' => 'new']));
        $id = $this->mgr()->backups()[0]['id'];
        $this->mgr()->restore($id);
        $this->assertSame("<?php // v1\n", file_get_contents($this->base . '/app/Hello.php'));
        $this->assertFileDoesNotExist($this->base . '/app/New/Feature.php');
        $this->assertSame('0.1.0', $this->mgr()->currentVersion());
    }

    public function test_rejects_path_traversal_and_forbidden_locations(): void
    {
        foreach (['../evil.php', 'app/../../evil.php', '/etc/passwd', 'app\\x.php', '.env', 'vendor/autoload.php', 'storage/app/x', 'bootstrap/app.php',
                  'composer.json', 'public/shell.php', 'public/.htaccess', 'app/.hidden.php', 'index.php'] as $bad) {
            $this->rejects($this->zip([$bad => 'x']), '');
        }
        $this->assertSame('0.1.0', $this->mgr()->currentVersion());
        $this->assertSame('SECRET=1', file_get_contents($this->base . '/.env'));
    }

    public function test_rejects_tampered_or_unlisted_files(): void
    {
        $this->rejects($this->zip(['app/A.php' => 'real'], [], ['app/A.php' => hash('sha256', 'different'), 'VERSION' => hash('sha256', "0.2.0\n")]), 'checksum');
        $this->rejects($this->zip(['app/A.php' => 'x'], [], ['VERSION' => hash('sha256', "0.2.0\n")]), 'not listed');
        $this->rejects($this->zip(['app/A.php' => 'x'], [], ['app/A.php' => hash('sha256', 'x'), 'app/B.php' => hash('sha256', 'y'), 'VERSION' => hash('sha256', "0.2.0\n")]), 'missing in the zip');
    }

    public function test_rejects_bad_zip_and_missing_manifest(): void
    {
        file_put_contents($this->tmp . '/bad.zip', 'not a zip');
        $this->rejects($this->tmp . '/bad.zip', 'not a valid zip');
        $z = new ZipArchive();
        $z->open($this->tmp . '/nomf.zip', ZipArchive::CREATE);
        $z->addFromString('app/A.php', 'x');
        $z->close();
        $this->rejects($this->tmp . '/nomf.zip', 'update.json is missing');
    }

    public function test_version_rules(): void
    {
        $this->rejects($this->zip(['app/A.php' => 'x'], ['version' => '0.1.0']), 'not newer');
        $this->rejects($this->zip(['app/A.php' => 'x'], ['version' => '0.0.9']), 'not newer');
        $this->rejects($this->zip(['app/A.php' => 'x'], ['version' => '0.3.0', 'min_version' => '0.2.0']), 'needs version 0.2.0');
        $this->rejects($this->zip(['app/A.php' => 'x'], ['version' => 'abc']), 'Version must');
    }

    public function test_composer_requirement_is_checked_before_anything_changes(): void
    {
        $this->rejects($this->zip(['app/Hello.php' => 'changed'], ['composer_requires' => ['missing/pkg']]), 'composer require missing/pkg');
        $this->assertSame("<?php // v1\n", file_get_contents($this->base . '/app/Hello.php'));
        $r = $this->mgr()->apply($this->zip(['app/Hello.php' => 'ok'], ['composer_requires' => ['present/pkg']]));
        $this->assertSame('0.2.0', $r['to']);
    }

    public function test_restore_rejects_bad_ids(): void
    {
        $this->expectException(UpdateException::class);
        $this->mgr()->restore('../../etc/passwd');
    }

    public function test_sequential_updates_and_backup_listing(): void
    {
        $this->mgr()->apply($this->zip(['app/Hello.php' => 'v2'], ['version' => '0.2.0']));
        sleep(1);
        $this->mgr()->apply($this->zip(['app/Hello.php' => 'v3'], ['version' => '0.3.0']));
        $b = $this->mgr()->backups();
        $this->assertCount(2, $b);
        $this->assertSame('0.2.0', $b[0]['from']);   // নতুন আগে
        $this->mgr()->restore($b[0]['id']);
        $this->assertSame('v2', file_get_contents($this->base . '/app/Hello.php'));
        $this->assertSame('0.2.0', $this->mgr()->currentVersion());
    }
}
