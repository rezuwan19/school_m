<?php

use App\Http\Controllers\BackupController;
use Illuminate\Support\Facades\Route;

// System Backup & Restore Center (Super Admin / staff.manage only)
Route::middleware('can:staff.manage')->prefix('admin/backups')->group(function () {
    Route::get('/', [BackupController::class, 'index'])->name('admin.backups.index');
    Route::post('/', [BackupController::class, 'store'])->name('admin.backups.store');
    Route::post('/restore', [BackupController::class, 'restore'])->name('admin.backups.restore');
    Route::get('/{filename}/download', [BackupController::class, 'download'])->name('admin.backups.download');
    Route::delete('/{filename}', [BackupController::class, 'destroy'])->name('admin.backups.destroy');
});
