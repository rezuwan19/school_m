<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\Biometric\ZktecoAdmsController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ReceiptVerifyController;
use App\Http\Middleware\AuditMutationMiddleware;
use Illuminate\Support\Facades\Route;

// ZKTeco ADMS / TA Push biometric endpoints (CSRF-exempt, device-authenticated via SN + optional token)
Route::prefix('iclock')
    ->withoutMiddleware([AuditMutationMiddleware::class])
    ->middleware('throttle:120,1')
    ->group(function () {
        Route::get('/cdata', [ZktecoAdmsController::class, 'handshake'])->name('biometric.iclock.handshake');
        Route::post('/cdata', [ZktecoAdmsController::class, 'receive'])->name('biometric.iclock.receive');
        Route::get('/getrequest', [ZktecoAdmsController::class, 'getRequest'])->name('biometric.iclock.getrequest');
        Route::post('/devicecmd', [ZktecoAdmsController::class, 'deviceCmd'])->name('biometric.iclock.devicecmd');
    });

// Public QR-verified Money Receipt & Direct PDF Download (no login required for guardians)
Route::get('/verify/receipt/{receiptNo}', [ReceiptVerifyController::class, 'show'])->name('receipts.verify');
Route::get('/verify/receipt/{receiptNo}/pdf', [ReceiptVerifyController::class, 'pdf'])->name('receipts.verify.pdf');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/', DashboardController::class)->name('dashboard');

    // নতুন মডিউল শুধু routes/modules/ ফোল্ডারে ফাইল যোগ করলেই চালু হয় (আপডেট-জিপ দিয়ে)
    foreach (glob(__DIR__ . '/modules/*.php') ?: [] as $file) {
        require $file;
    }
});
