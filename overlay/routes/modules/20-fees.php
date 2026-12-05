<?php

use App\Http\Controllers\FeeApprovalController;
use App\Http\Controllers\FeeController;
use Illuminate\Support\Facades\Route;

// v0.1.2 ফি মডিউল: ক্লাসভিত্তিক তালিকা, অটো ইনভয়েস, রিপোর্ট। (মূল ফি রুট routes/modules/00-core.php-তে আছে)
Route::middleware('can:fees.invoice')->prefix('fees')->group(function () {
    Route::get('/structure', [FeeController::class, 'structure'])->name('fees.structure');
    Route::post('/structure', [FeeController::class, 'saveStructure'])->name('fees.structure.save');
    Route::post('/structure/copy', [FeeController::class, 'copyStructure'])->name('fees.structure.copy');
    Route::get('/generate', [FeeController::class, 'generateForm'])->name('fees.generate');
    Route::post('/generate', [FeeController::class, 'generate'])->name('fees.generate.run');
    Route::get('/dues', [FeeController::class, 'dues'])->name('fees.dues');
    Route::get('/collection', [FeeController::class, 'collection'])->name('fees.collection');
});

Route::prefix('fees/approvals')->group(function () {
    Route::get('/', [FeeApprovalController::class, 'index'])->name('fees.approvals');
    Route::post('/opening-due/{openingDue}/accountant', [FeeApprovalController::class, 'accountantSubmitOpeningDue'])->name('fees.approvals.opening_due.accountant');
    Route::post('/opening-due/{openingDue}/head', [FeeApprovalController::class, 'headReviewOpeningDue'])->name('fees.approvals.opening_due.head');
    Route::post('/admit-override', [FeeApprovalController::class, 'requestAdmitOverride'])->name('fees.approvals.admit_override.request');
    Route::post('/admit-override/{override}/review', [FeeApprovalController::class, 'reviewAdmitOverride'])->name('fees.approvals.admit_override.review');
});
