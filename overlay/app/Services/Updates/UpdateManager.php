<?php

declare(strict_types=1);

namespace App\Services\Updates;

use Closure;
use ZipArchive;

/**
 * ব্রাউজার থেকে জিপ আপলোড করে আপডেট (পুরনো admitcard সিস্টেমের মতো)।
 * ফ্রেমওয়ার্ক ছাড়াই কাজ করে, তাই আলাদাভাবে টেস্ট করা যায়।
 *
 * জিপের নিয়ম:
 *  - মূলে `update.json` (name, version, min_version?, description?, composer_requires?, files{পথ: sha256})
 *  - শুধু অনুমোদিত ফোল্ডারে ফাইল (app/, routes/, resources/, database/migrations/ ...) এবং `VERSION`
 *  - .env, vendor/, storage/, bootstrap/, composer.json, public/*.php নিষিদ্ধ; ".." বা ডট-ফাইল নিষিদ্ধ
 *  - প্রতিটি ফাইলের sha256 মিলতে হবে; তালিকার বাইরের ফাইল থাকলে বাতিল
 *  - আপডেটের আগে বদলানো ফাইলগুলোর ব্যাকআপ হয়; ভুল হলে নিজে থেকে আগের অবস্থায় ফেরে
 */
final class UpdateManager
{
    public const ALLOWED_DIRS = ['app/', 'routes/', 'resources/', 'database/migrations/', 'database/seeders/', 'database/factories/', 'config/', 'public/', 'lang/', 'tests/'];
    public const ALLOWED_ROOT_FILES = ['VERSION'];
    public const MAX_FILES = 5000;
    public const MAX_FILE_BYTES = 20 * 1024 * 1024;
    public const MAX_TOTAL_BYTES = 100 * 1024 * 1024;
    public const KEEP_BACKUPS = 10;

    /** @param Closure(string): bool|null $composerHas  প্যাকেজ ইনস্টল আছে কি না (টেস্টে বদলানো যায়) */
    public function __construct(
        private string $base,
        private string $storage,
        private ?Closure $composerHas = null,
    ) {
        $this->base = rtrim($base, '/');
        $this->storage = rtrim($storage, '/');
    }

    public function currentVersion(): string
    {
        $f = $this->base . '/VERSION';

        return is_file($f) ? trim((string) file_get_contents($f)) : '0.0.0';
    }

    // ------------------------------------------------------------------ যাচাই

    public function inspect(string $zipPath, bool $allowOlder = false): UpdatePackage
    {
        $z = new ZipArchive();
        if ($z->open($zipPath) !== true) {
            throw new UpdateException('This is not a valid zip file.');
        }
        try {
            if ($z->numFiles > self::MAX_FILES + 1000) {
                throw new UpdateException('The zip has too many files.');
            }
            $raw = $z->getFromName('update.json');
            if ($raw === false) {
                throw new UpdateException('update.json is missing: this is not an update package for this system.');
            }
            $m = json_decode($raw, true);
            if (! is_array($m) || ! is_string($m['name'] ?? null) || ! is_string($m['version'] ?? null) || ! is_array($m['files'] ?? null)) {
                throw new UpdateException('update.json is not valid.');
            }
            if (! preg_match('/^\d+\.\d+\.\d+$/', $m['version'])) {
                throw new UpdateException('Version must look like 1.2.3.');
            }

            $actual = [];
            $total = 0;
            for ($i = 0; $i < $z->numFiles; $i++) {
                $st = $z->statIndex($i);
                $name = (string) $st['name'];
                if (str_ends_with($name, '/') || $name === 'update.json') {
                    continue;
                }
                $path = $this->safePath($name);
                if ($z->getExternalAttributesIndex($i, $opsys, $attr) && $opsys === ZipArchive::OPSYS_UNIX && (($attr >> 16) & 0170000) === 0120000) {
                    throw new UpdateException("Symbolic links are not allowed: {$name}");
                }
                if ($st['size'] > self::MAX_FILE_BYTES) {
                    throw new UpdateException("File too large: {$name}");
                }
                $total += $st['size'];
                if ($total > self::MAX_TOTAL_BYTES) {
                    throw new UpdateException('The package is too large when unpacked.');
                }
                $actual[$path] = $i;
            }
            if (count($actual) > self::MAX_FILES) {
                throw new UpdateException('The zip has too many files.');
            }

            $declared = [];
            foreach ($m['files'] as $p => $hash) {
                $declared[$this->safePath((string) $p)] = (string) $hash;
            }
            foreach (array_keys($actual) as $p) {
                if (! isset($declared[$p])) {
                    throw new UpdateException("File not listed in update.json: {$p}");
                }
            }
            foreach ($declared as $p => $hash) {
                if (! isset($actual[$p])) {
                    throw new UpdateException("File listed but missing in the zip: {$p}");
                }
                if (! hash_equals(strtolower($hash), hash('sha256', (string) $z->getFromIndex($actual[$p])))) {
                    throw new UpdateException("File does not match its checksum (damaged or changed): {$p}");
                }
            }
        } finally {
            $z->close();
        }

        $cur = $this->currentVersion();
        $min = isset($m['min_version']) && is_string($m['min_version']) ? $m['min_version'] : null;
        if ($min !== null && version_compare($cur, $min, '<')) {
            throw new UpdateException("This update needs version {$min} or newer first (installed: {$cur}).");
        }
        if (! $allowOlder && version_compare($m['version'], $cur, '<=')) {
            throw new UpdateException("Version {$m['version']} is not newer than the installed version {$cur}.");
        }
        $req = array_values(array_filter((array) ($m['composer_requires'] ?? []), 'is_string'));
        foreach ($req as $pkg) {
            if (! $this->hasComposerPackage($pkg)) {
                throw new UpdateException("This update needs the library \"{$pkg}\". Run: composer require {$pkg}  - then upload again. Nothing was changed.");
            }
        }

        return new UpdatePackage($m['name'], $m['version'], $min, (string) ($m['description'] ?? ''), $req, $declared);
    }

    /** একটি পথ নিরাপদ কি না ও অনুমোদিত কি না; নাহলে UpdateException */
    public function safePath(string $name): string
    {
        if ($name === '' || str_contains($name, "\0") || str_contains($name, '\\') || str_starts_with($name, '/') || preg_match('#^[A-Za-z]:#', $name)) {
            throw new UpdateException("Unsafe file path: {$name}");
        }
        foreach (explode('/', $name) as $seg) {
            if ($seg === '' || $seg === '.' || $seg === '..' || $seg[0] === '.') {
                throw new UpdateException("Unsafe file path: {$name}");
            }
        }
        if (in_array($name, self::ALLOWED_ROOT_FILES, true)) {
            return $name;
        }
        foreach (self::ALLOWED_DIRS as $dir) {
            if (str_starts_with($name, $dir)) {
                if (str_starts_with($name, 'public/') && preg_match('/\.(php\d?|phtml|phar|sh|cgi)$/i', $name)) {
                    throw new UpdateException("Executable files are not allowed in public/: {$name}");
                }

                return $name;
            }
        }
        throw new UpdateException("This location is not allowed in an update: {$name}");
    }

    // ------------------------------------------------------------------ প্রয়োগ

    /** @return array{id: string, name: string, from: string, to: string, files: int} */
    public function apply(string $zipPath, bool $allowOlder = false): array
    {
        $pkg = $this->inspect($zipPath, $allowOlder);
        $this->ensureDir($this->storage . '/update-backups');

        $lock = fopen($this->storage . '/update.lock', 'c');
        if (! $lock || ! flock($lock, LOCK_EX | LOCK_NB)) {
            throw new UpdateException('Another update is running. Try again in a minute.');
        }
        try {
            $from = $this->currentVersion();
            $id = date('Ymd-His') . '-v' . $from . '-to-v' . $pkg->version;
            $this->makeBackup($id, $from, $pkg);

            $z = new ZipArchive();
            $z->open($zipPath);
            try {
                foreach (array_keys($pkg->files) as $path) {
                    $this->writeAtomic($this->base . '/' . $path, (string) $z->getFromName($path));
                }
                $this->writeAtomic($this->base . '/VERSION', $pkg->version . "\n");
            } catch (\Throwable $e) {
                $z->close();
                $this->restore($id, true);
                throw new UpdateException('The update failed and the previous files were restored: ' . $e->getMessage());
            }
            $z->close();

            $this->log(['at' => date('c'), 'action' => 'update', 'name' => $pkg->name, 'from' => $from, 'to' => $pkg->version, 'files' => count($pkg->files)]);
            $this->prune();

            return ['id' => $id, 'name' => $pkg->name, 'from' => $from, 'to' => $pkg->version, 'files' => count($pkg->files)];
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function makeBackup(string $id, string $from, UpdatePackage $pkg): void
    {
        $file = $this->storage . '/update-backups/' . $id . '.zip';
        $b = new ZipArchive();
        if ($b->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new UpdateException('Could not create the backup file. Check folder permissions (storage).');
        }
        $replaced = [];
        $created = [];
        foreach (array_keys($pkg->files) as $path) {
            $full = $this->base . '/' . $path;
            if (is_file($full)) {
                $b->addFile($full, 'files/' . $path);
                $replaced[] = $path;
            } else {
                $created[] = $path;
            }
        }
        $b->addFromString('backup.json', json_encode([
            'id' => $id, 'name' => $pkg->name, 'from_version' => $from, 'to_version' => $pkg->version,
            'created_at' => date('c'), 'replaced' => $replaced, 'created' => $created,
        ], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
        if (! $b->close()) {
            throw new UpdateException('Could not write the backup file. Check folder permissions (storage).');
        }
    }

    /** @return list<array{id: string, name: string, from: string, to: string, created_at: string, files: int}> নতুন আগে */
    public function backups(): array
    {
        $out = [];
        foreach (glob($this->storage . '/update-backups/*.zip') ?: [] as $f) {
            $z = new ZipArchive();
            if ($z->open($f) !== true) {
                continue;
            }
            $j = json_decode((string) $z->getFromName('backup.json'), true);
            $z->close();
            if (is_array($j)) {
                $out[] = [
                    'id' => (string) $j['id'], 'name' => (string) ($j['name'] ?? ''), 'from' => (string) $j['from_version'],
                    'to' => (string) $j['to_version'], 'created_at' => (string) $j['created_at'],
                    'files' => count($j['replaced']) + count($j['created']),
                ];
            }
        }
        usort($out, fn ($a, $b) => strcmp($b['id'], $a['id']));

        return $out;
    }

    /** ব্যাকআপ থেকে আগের অবস্থায় ফেরা। (ডাটাবেস মাইগ্রেশন ফেরত যায় না) */
    public function restore(string $id, bool $silent = false): void
    {
        if (! preg_match('/^[0-9A-Za-z._-]+$/', $id)) {
            throw new UpdateException('Invalid backup id.');
        }
        $file = $this->storage . '/update-backups/' . $id . '.zip';
        $z = new ZipArchive();
        if (! is_file($file) || $z->open($file) !== true) {
            throw new UpdateException('Backup not found.');
        }
        $j = json_decode((string) $z->getFromName('backup.json'), true);
        if (! is_array($j)) {
            $z->close();
            throw new UpdateException('Backup is damaged.');
        }
        foreach ($j['replaced'] as $path) {
            $this->writeAtomic($this->base . '/' . $this->safePath($path), (string) $z->getFromName('files/' . $path));
        }
        foreach ($j['created'] as $path) {
            $full = $this->base . '/' . $this->safePath($path);
            if (is_file($full)) {
                unlink($full);
            }
        }
        $z->close();
        $this->writeAtomic($this->base . '/VERSION', $j['from_version'] . "\n");
        if (! $silent) {
            $this->log(['at' => date('c'), 'action' => 'restore', 'backup' => $id, 'to' => $j['from_version']]);
        }
    }

    /** @return list<array<string, mixed>> */
    public function history(int $limit = 20): array
    {
        $f = $this->storage . '/update-history.log';
        if (! is_file($f)) {
            return [];
        }
        $rows = array_map(fn ($l) => json_decode($l, true), array_filter(explode("\n", (string) file_get_contents($f))));

        return array_slice(array_reverse(array_values(array_filter($rows))), 0, $limit);
    }

    // ------------------------------------------------------------------ সহায়ক

    private function hasComposerPackage(string $pkg): bool
    {
        if ($this->composerHas) {
            return ($this->composerHas)($pkg);
        }

        return class_exists(\Composer\InstalledVersions::class) && \Composer\InstalledVersions::isInstalled($pkg);
    }

    private function ensureDir(string $dir): void
    {
        if (! is_dir($dir) && ! mkdir($dir, 0775, true) && ! is_dir($dir)) {
            throw new UpdateException("Could not create folder: {$dir}");
        }
    }

    private function writeAtomic(string $target, string $content): void
    {
        $this->ensureDir(dirname($target));
        $tmp = $target . '.upd-tmp';
        if (file_put_contents($tmp, $content) === false || ! rename($tmp, $target)) {
            @unlink($tmp);
            throw new UpdateException("Could not write {$target}. Check folder permissions.");
        }
    }

    /** @param array<string, mixed> $row */
    private function log(array $row): void
    {
        $this->ensureDir($this->storage);
        file_put_contents($this->storage . '/update-history.log', json_encode($row, JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND);
    }

    private function prune(): void
    {
        $files = glob($this->storage . '/update-backups/*.zip') ?: [];
        rsort($files);
        foreach (array_slice($files, self::KEEP_BACKUPS) as $f) {
            @unlink($f);
        }
    }
}
