<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Services\System\BackupService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class BackupController extends Controller
{
    public function index(BackupService $service): View
    {
        $backups = $service->listBackups();
        $latest = $backups[0] ?? null;

        return view('backups.index', [
            'backups' => $backups,
            'latest' => $latest,
            'zipAvailable' => class_exists(\ZipArchive::class),
        ]);
    }

    public function store(Request $request, BackupService $service): RedirectResponse|BinaryFileResponse
    {
        $v = $request->validate([
            'mode' => ['nullable', 'in:db,full'],
            'download_now' => ['nullable', 'boolean'],
        ]);
        $mode = $v['mode'] ?? 'full';

        $created = $service->createBackup($mode);

        AuditLog::record(
            'backup.created',
            null,
            null,
            ['filename' => $created['name'], 'type' => $created['type'], 'size' => $created['size'], 'files_count' => $created['files_count']],
            $request->user()?->id,
            $request->ip(),
            "Created {$created['type']} ({$created['name']}, {$created['size_human']}) — replaced previous backup"
        );

        if ($request->boolean('download_now')) {
            return response()->download($created['path'], $created['name']);
        }

        return back()->with('status', "Full backup created ({$created['name']}, {$created['size_human']}). Previous backup replaced automatically.");
    }

    public function download(Request $request, string $filename, BackupService $service): BinaryFileResponse
    {
        $path = $service->resolvePath($filename);
        abort_unless($path !== null, 404, 'Backup file not found.');

        AuditLog::record(
            'backup.downloaded',
            null,
            null,
            ['filename' => basename($path)],
            $request->user()?->id,
            $request->ip(),
            'Downloaded backup ' . basename($path)
        );

        return response()->download($path, basename($path));
    }

    public function restore(Request $request, BackupService $service): RedirectResponse
    {
        $request->validate([
            'backup_zip' => ['nullable', 'file', 'mimes:zip', 'max:204800'],
            'server_filename' => ['nullable', 'string', 'max:120'],
            'confirm_restore' => ['required', 'accepted'],
        ]);

        $zipPath = null;
        $sourceLabel = '';

        if ($request->hasFile('backup_zip')) {
            $uploaded = $request->file('backup_zip');
            $zipPath = $uploaded->getRealPath();
            $sourceLabel = (string) $uploaded->getClientOriginalName();
        } elseif ($request->filled('server_filename')) {
            $zipPath = $service->resolvePath((string) $request->input('server_filename'));
            $sourceLabel = basename((string) $request->input('server_filename'));
        }

        if (! $zipPath || ! is_file($zipPath)) {
            return back()->withErrors(['backup_zip' => 'Please upload a valid backup .zip file or select the saved server backup.']);
        }

        try {
            $res = $service->restoreFromZip($zipPath);
        } catch (\Throwable $e) {
            return back()->withErrors(['backup_zip' => 'Restore failed: ' . $e->getMessage()]);
        }

        AuditLog::record(
            'backup.restored',
            null,
            null,
            ['source' => $sourceLabel, 'statements' => $res['statements'], 'files_restored' => $res['files_restored']],
            $request->user()?->id,
            $request->ip(),
            "Restored full system from backup {$sourceLabel} ({$res['statements']} SQL statements, {$res['files_restored']} files)"
        );

        return back()->with('status', "System restored cleanly from '{$sourceLabel}' ({$res['statements']} SQL statements, {$res['files_restored']} uploaded files restored).");
    }

    public function destroy(Request $request, string $filename, BackupService $service): RedirectResponse
    {
        $clean = basename($filename);
        abort_unless($service->deleteBackup($clean), 404, 'Backup file not found.');

        AuditLog::record(
            'backup.deleted',
            null,
            ['filename' => $clean],
            null,
            $request->user()?->id,
            $request->ip(),
            "Deleted backup {$clean}"
        );

        return back()->with('status', "Backup '{$clean}' deleted.");
    }
}
