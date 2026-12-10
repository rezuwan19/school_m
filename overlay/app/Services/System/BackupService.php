<?php

namespace App\Services\System;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use ZipArchive;

class BackupService
{
    public const MAX_RETAINED_BACKUPS = 14;

    public function backupDir(): string
    {
        $dir = storage_path('app/backups');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        return $dir;
    }

    /**
     * List all existing backup archives sorted newest-first.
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
            $type = str_contains($name, '_full_') ? 'Full (DB + Files)' : 'Database Only';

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
     * Create a database-only or full (database + uploaded documents/photos) backup.
     *
     * @return array{name: string, path: string, size: int, size_human: string, type: string}
     */
    public function createBackup(string $mode = 'db'): array
    {
        $mode = $mode === 'full' ? 'full' : 'db';
        $dir = $this->backupDir();
        $stamp = date('Ymd_His');
        $prefix = $mode === 'full' ? 'school_backup_full_' : 'school_backup_db_';

        $sqlDump = $this->dumpDatabaseToString();

        if (class_exists(ZipArchive::class)) {
            $filename = $prefix . $stamp . '.zip';
            $fullPath = $dir . DIRECTORY_SEPARATOR . $filename;

            $zip = new ZipArchive();
            if ($zip->open($fullPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Could not create backup ZIP archive.');
            }

            $zip->addFromString('database.sql', $sqlDump);

            if ($mode === 'full') {
                $this->addStorageFilesToZip($zip);
            }

            $zip->close();
        } else {
            // Fallback when PHP zip extension is unavailable: save raw SQL dump
            $filename = 'school_backup_db_' . $stamp . '.sql';
            $fullPath = $dir . DIRECTORY_SEPARATOR . $filename;
            file_put_contents($fullPath, $sqlDump);
        }

        $this->pruneOldBackups(self::MAX_RETAINED_BACKUPS);

        $size = (int) filesize($fullPath);

        return [
            'name' => $filename,
            'path' => $fullPath,
            'size' => $size,
            'size_human' => $this->formatBytes($size),
            'type' => $mode === 'full' ? 'Full (DB + Files)' : 'Database Only',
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

    public function pruneOldBackups(int $keep = self::MAX_RETAINED_BACKUPS): int
    {
        $all = $this->listBackups();
        if (count($all) <= $keep) {
            return 0;
        }

        $removed = 0;
        foreach (array_slice($all, $keep) as $old) {
            if ($this->deleteBackup($old['name'])) {
                $removed++;
            }
        }

        return $removed;
    }

    public function isValidFilename(string $name): bool
    {
        return (bool) preg_match('/^school_backup_(db|full)_\d{8}_\d{6}\.(zip|sql)$/', $name);
    }

    /**
     * Dump the current database cleanly using pure-PHP PDO (works on MySQL, MariaDB, and SQLite).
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

        // SQLite portable SQL dump
        $out[] = 'PRAGMA foreign_keys=OFF;';
        $out[] = 'BEGIN TRANSACTION;';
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

        $out[] = 'COMMIT;';
        $out[] = 'PRAGMA foreign_keys=ON;';

        return implode("\n", $out) . "\n";
    }

    private function addStorageFilesToZip(ZipArchive $zip): void
    {
        $roots = [
            'files/private' => storage_path('app/private'),
            'files/public' => storage_path('app/public'),
        ];

        foreach ($roots as $zipPrefix => $rootDir) {
            if (! is_dir($rootDir)) {
                continue;
            }
            $iter = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($rootDir, RecursiveDirectoryIterator::SKIP_DOTS),
                RecursiveIteratorIterator::LEAVES_ONLY
            );
            foreach ($iter as $file) {
                if (! $file->isFile()) {
                    continue;
                }
                $real = $file->getRealPath();
                if (! $real) {
                    continue;
                }
                $rel = ltrim(str_replace([$rootDir, '\\'], ['', '/'], $real), '/');
                $zip->addFile($real, $zipPrefix . '/' . $rel);
            }
        }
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
