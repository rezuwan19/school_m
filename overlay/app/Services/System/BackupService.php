<?php

namespace App\Services\System;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use ZipArchive;

class BackupService
{
    /** Keep only the single latest backup on the server; creating a new one replaces the previous. */
    public const MAX_RETAINED_BACKUPS = 1;

    public function backupDir(): string
    {
        $dir = storage_path('app/backups');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        return $dir;
    }

    /**
     * List existing backup archives sorted newest-first.
     *
     * @return list<array{name: string, type: string, size: int, size_human: string, created_at: string, timestamp: int}>
     */
    public function listBackups(): array
    {
        $dir = $this->backupDir();
        $files = glob($dir . DIRECTORY_SEPARATOR . 'school_backup_*.*') ?: [];
        $list = [];

        foreach ($files as $path) {
            if (! is_file($path)) {
                continue;
            }
            $name = basename($path);
            if (! $this->isValidFilename($name)) {
                continue;
            }
            $size = (int) filesize($path);
            $mtime = (int) filemtime($path);
            $type = str_contains($name, '_full_') ? 'Full Backup (DB + Files)' : 'Database Only';

            $list[] = [
                'name' => $name,
                'type' => $type,
                'size' => $size,
                'size_human' => $this->formatBytes($size),
                'created_at' => date('Y-m-d H:i:s', $mtime),
                'timestamp' => $mtime,
            ];
        }

        usort($list, fn (array $a, array $b) => $b['timestamp'] <=> $a['timestamp']);

        return $list;
    }

    /**
     * Create a complete backup ZIP (database + all uploaded photos/docs + manifest)
     * and automatically delete all previous backups on the server so only the latest remains.
     *
     * @return array{name: string, path: string, size: int, size_human: string, type: string, files_count: int}
     */
    public function createBackup(string $mode = 'full'): array
    {
        $mode = $mode === 'db' ? 'db' : 'full';
        $dir = $this->backupDir();
        $stamp = date('Ymd_His');
        $prefix = $mode === 'full' ? 'school_backup_full_' : 'school_backup_db_';

        $sqlDump = $this->dumpDatabaseToString();
        $filesCount = 0;

        if (class_exists(ZipArchive::class)) {
            $filename = $prefix . $stamp . '.zip';
            $fullPath = $dir . DIRECTORY_SEPARATOR . $filename;

            $zip = new ZipArchive();
            if ($zip->open($fullPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Could not create backup ZIP archive.');
            }

            $zip->addFromString('database.sql', $sqlDump);

            if ($mode === 'full') {
                $filesCount = $this->addStorageFilesToZip($zip);
            }

            $manifest = [
                'app' => 'School SMS',
                'mode' => $mode,
                'driver' => DB::connection()->getDriverName(),
                'created_at' => now()->toIso8601String(),
                'database_sha256' => hash('sha256', $sqlDump),
                'files_count' => $filesCount,
            ];
            $zip->addFromString('manifest.json', json_encode($manifest, JSON_PRETTY_PRINT));
            $zip->close();
        } else {
            $filename = 'school_backup_db_' . $stamp . '.sql';
            $fullPath = $dir . DIRECTORY_SEPARATOR . $filename;
            file_put_contents($fullPath, $sqlDump);
        }

        // Automatically remove every older backup so only this latest backup remains on the server
        foreach (glob($dir . DIRECTORY_SEPARATOR . 'school_backup_*.*') ?: [] as $existingPath) {
            if (is_file($existingPath) && basename($existingPath) !== $filename) {
                @unlink($existingPath);
            }
        }

        $size = (int) filesize($fullPath);

        return [
            'name' => $filename,
            'path' => $fullPath,
            'size' => $size,
            'size_human' => $this->formatBytes($size),
            'type' => $mode === 'full' ? 'Full Backup (DB + Files)' : 'Database Only',
            'files_count' => $filesCount,
        ];
    }

    /**
     * Restore complete database and uploaded files from a backup ZIP archive.
     *
     * @return array{statements: int, files_restored: int}
     */
    public function restoreFromZip(string $zipPath): array
    {
        if (! is_file($zipPath)) {
            throw new RuntimeException('Backup ZIP file not found.');
        }
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('PHP ZipArchive extension is required to restore a backup ZIP.');
        }

        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException('Invalid or corrupted ZIP archive.');
        }

        try {
            $sqlDump = $zip->getFromName('database.sql');
            if ($sqlDump === false || trim($sqlDump) === '') {
                throw new RuntimeException('Backup ZIP is missing database.sql.');
            }

            // Optional integrity check if manifest.json is present
            $manifestRaw = $zip->getFromName('manifest.json');
            if ($manifestRaw !== false) {
                $manifest = json_decode($manifestRaw, true);
                if (is_array($manifest) && ! empty($manifest['database_sha256'])) {
                    $actualHash = hash('sha256', $sqlDump);
                    if (! hash_equals((string) $manifest['database_sha256'], $actualHash)) {
                        throw new RuntimeException('Backup integrity check failed: database.sql checksum mismatch.');
                    }
                }
            }

            // 1. Restore database statements
            $statementsExecuted = $this->executeSqlDump($sqlDump);

            // 2. Restore uploaded files (files/private/* and files/public/*) with zip-slip protection
            $filesRestored = 0;
            $privateRoot = storage_path('app/private');
            $publicRoot = storage_path('app/public');

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entryName = $zip->getNameIndex($i);
                if (! is_string($entryName) || str_ends_with($entryName, '/')) {
                    continue;
                }
                if (str_contains($entryName, '..') || str_starts_with($entryName, '/')) {
                    continue;
                }

                $targetPath = null;
                if (str_starts_with($entryName, 'files/private/')) {
                    $rel = substr($entryName, strlen('files/private/'));
                    $targetPath = $privateRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
                } elseif (str_starts_with($entryName, 'files/public/')) {
                    $rel = substr($entryName, strlen('files/public/'));
                    $targetPath = $publicRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
                }

                if ($targetPath === null) {
                    continue;
                }

                $parentDir = dirname($targetPath);
                if (! is_dir($parentDir)) {
                    mkdir($parentDir, 0755, true);
                }

                $bytes = $zip->getFromIndex($i);
                if ($bytes !== false) {
                    file_put_contents($targetPath, $bytes);
                    $filesRestored++;
                }
            }
        } finally {
            $zip->close();
        }

        try {
            Artisan::call('cache:clear');
        } catch (\Throwable) {
            // Safe to ignore in restricted environments
        }

        return [
            'statements' => $statementsExecuted,
            'files_restored' => $filesRestored,
        ];
    }

    public function resolvePath(string $filename): ?string
    {
        $clean = basename($filename);
        if (! $this->isValidFilename($clean)) {
            return null;
        }

        $path = $this->backupDir() . DIRECTORY_SEPARATOR . $clean;

        return is_file($path) ? $path : null;
    }

    public function deleteBackup(string $filename): bool
    {
        $path = $this->resolvePath($filename);
        if (! $path) {
            return false;
        }

        return @unlink($path);
    }

    public function isValidFilename(string $name): bool
    {
        return (bool) preg_match('/^school_backup_(db|full)_\d{8}_\d{6}\.(zip|sql)$/', $name);
    }

    /**
     * Execute a SQL dump safely statement-by-statement (respecting quoted strings & escapes).
     */
    private function executeSqlDump(string $sql): int
    {
        $conn = DB::connection();
        $driver = $conn->getDriverName();
        $pdo = $conn->getPdo();

        $statements = $this->splitSqlStatements($sql);
        $count = 0;

        if ($driver === 'mysql' || $driver === 'mariadb') {
            $pdo->exec('SET FOREIGN_KEY_CHECKS=0;');
        } elseif ($driver === 'sqlite') {
            $pdo->exec('PRAGMA foreign_keys=OFF;');
        }

        try {
            foreach ($statements as $stmt) {
                $trimmed = trim($stmt);
                if ($trimmed === '') {
                    continue;
                }
                // Skip transaction wrappers inside dump if already inside a PHPUnit/DB transaction
                $upper = strtoupper($trimmed);
                if (in_array($upper, ['BEGIN TRANSACTION', 'BEGIN', 'COMMIT'], true)) {
                    continue;
                }
                $pdo->exec($trimmed);
                $count++;
            }
        } finally {
            if ($driver === 'mysql' || $driver === 'mariadb') {
                $pdo->exec('SET FOREIGN_KEY_CHECKS=1;');
            } elseif ($driver === 'sqlite') {
                $pdo->exec('PRAGMA foreign_keys=ON;');
            }
        }

        return $count;
    }

    /**
     * Split SQL dump into individual statements without breaking on semicolons inside quotes.
     *
     * @return list<string>
     */
    private function splitSqlStatements(string $sql): array
    {
        $statements = [];
        $buf = '';
        $len = strlen($sql);
        $inSingle = false;
        $inDouble = false;

        for ($i = 0; $i < $len; $i++) {
            $ch = $sql[$i];
            $next = ($i + 1 < $len) ? $sql[$i + 1] : '';

            // Skip -- line comments when outside quotes
            if (! $inSingle && ! $inDouble && $ch === '-' && $next === '-') {
                while ($i < $len && $sql[$i] !== "\n") {
                    $i++;
                }
                continue;
            }

            if ($ch === "'" && ! $inDouble) {
                if ($inSingle && $next === "'") {
                    $buf .= "''";
                    $i++;
                    continue;
                }
                $inSingle = ! $inSingle;
                $buf .= $ch;
                continue;
            }

            if ($ch === '"' && ! $inSingle) {
                if ($inDouble && $next === '"') {
                    $buf .= '""';
                    $i++;
                    continue;
                }
                $inDouble = ! $inDouble;
                $buf .= $ch;
                continue;
            }

            if ($ch === '\\' && ($inSingle || $inDouble) && $i + 1 < $len) {
                $buf .= $ch . $next;
                $i++;
                continue;
            }

            if ($ch === ';' && ! $inSingle && ! $inDouble) {
                if (trim($buf) !== '') {
                    $statements[] = trim($buf);
                }
                $buf = '';
                continue;
            }

            $buf .= $ch;
        }

        if (trim($buf) !== '') {
            $statements[] = trim($buf);
        }

        return $statements;
    }

    /**
     * Dump the current database cleanly using pure-PHP PDO (MySQL, MariaDB, SQLite).
     */
    private function dumpDatabaseToString(): string
    {
        $conn = DB::connection();
        $driver = $conn->getDriverName();
        $pdo = $conn->getPdo();

        $out = [];
        $out[] = '-- School SMS Database Backup';
        $out[] = '-- Generated at: ' . now()->toIso8601String();
        $out[] = '-- Driver: ' . $driver;
        $out[] = '';

        if ($driver === 'mysql' || $driver === 'mariadb') {
            $out[] = 'SET FOREIGN_KEY_CHECKS=0;';
            $out[] = 'SET SQL_MODE="NO_AUTO_VALUE_ON_ZERO";';
            $out[] = '';

            $tables = $conn->select('SHOW TABLES');
            foreach ($tables as $row) {
                $table = (string) array_values((array) $row)[0];
                $create = $conn->selectOne("SHOW CREATE TABLE `{$table}`");
                $createSql = (string) array_values((array) $create)[1];

                $out[] = "-- Table: `{$table}`";
                $out[] = "DROP TABLE IF EXISTS `{$table}`;";
                $out[] = $createSql . ';';
                $out[] = '';

                $rows = $conn->table($table)->get();
                foreach ($rows as $r) {
                    $arr = (array) $r;
                    $cols = array_map(fn ($c) => "`{$c}`", array_keys($arr));
                    $vals = array_map(fn ($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), array_values($arr));
                    $out[] = 'INSERT INTO `' . $table . '` (' . implode(', ', $cols) . ') VALUES (' . implode(', ', $vals) . ');';
                }
                $out[] = '';
            }

            $out[] = 'SET FOREIGN_KEY_CHECKS=1;';

            return implode("\n", $out) . "\n";
        }

        $out[] = 'PRAGMA foreign_keys=OFF;';
        $out[] = '';

        $tables = $conn->select("SELECT name, sql FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name");
        foreach ($tables as $t) {
            $table = (string) $t->name;
            $out[] = "-- Table: {$table}";
            $out[] = "DROP TABLE IF EXISTS \"{$table}\";";
            if (! empty($t->sql)) {
                $out[] = $t->sql . ';';
            }

            $rows = $conn->table($table)->get();
            foreach ($rows as $r) {
                $arr = (array) $r;
                $cols = array_map(fn ($c) => '"' . str_replace('"', '""', (string) $c) . '"', array_keys($arr));
                $vals = array_map(fn ($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), array_values($arr));
                $out[] = 'INSERT INTO "' . $table . '" (' . implode(', ', $cols) . ') VALUES (' . implode(', ', $vals) . ');';
            }
            $out[] = '';
        }

        $out[] = 'PRAGMA foreign_keys=ON;';

        return implode("\n", $out) . "\n";
    }

    private function addStorageFilesToZip(ZipArchive $zip): int
    {
        $count = 0;
        $roots = [
            'files/private' => storage_path('app/private'),
            'files/public' => storage_path('app/public'),
        ];

        foreach ($roots as $zipPrefix => $rootDir) {
            $realRoot = realpath($rootDir);
            if (! $realRoot || ! is_dir($realRoot)) {
                continue;
            }
            $iter = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($realRoot, RecursiveDirectoryIterator::SKIP_DOTS),
                RecursiveIteratorIterator::LEAVES_ONLY
            );
            foreach ($iter as $file) {
                if (! $file->isFile() || $file->getFilename() === '.gitignore') {
                    continue;
                }
                $real = $file->getRealPath();
                if (! $real) {
                    continue;
                }
                $rel = ltrim(str_replace([$realRoot, '\\'], ['', '/'], $real), '/');
                $zip->addFile($real, $zipPrefix . '/' . $rel);
                $count++;
            }
        }

        return $count;
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 2) . ' MB';
        }
        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 1) . ' KB';
        }

        return $bytes . ' B';
    }
}
