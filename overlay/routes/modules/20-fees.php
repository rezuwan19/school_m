<?php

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
