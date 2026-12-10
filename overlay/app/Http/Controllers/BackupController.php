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
        $totalBytes = array_sum(array_column($backups, 'size'));

        return view('backups.index', [
            'backups' => $backups,
            'totalSizeHuman' => $totalBytes >= 1048576
                ? number_format($totalBytes / 1048576, 2) . ' MB'
                : number_format($totalBytes / 1024, 1) . ' KB',
            'maxRetained' => BackupService::MAX_RETAINED_BACKUPS,
            'zipAvailable' => class_exists(\ZipArchive::class),
        ]);
    }

    public function store(Request $request, BackupService $service): RedirectResponse
    {
        $v = $request->validate([
            'mode' => ['nullable', 'in:db,full'],
        ]);
        $mode = $v['mode'] ?? 'db';

        $created = $service->createBackup($mode);

        AuditLog::record(
            'backup.created',
            null,
            null,
            ['filename' => $created['name'], 'type' => $created['type'], 'size' => $created['size']],
            $request->user()?->id,
            $request->ip(),
            "Created {$created['type']} backup ({$created['name']}, {$created['size_human']})"
        );

        return back()->with('status', "Backup created: {$created['name']} ({$created['size_human']}).");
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
