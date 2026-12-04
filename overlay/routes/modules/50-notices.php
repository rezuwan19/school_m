<?php

use App\Http\Controllers\NoticeController;
use Illuminate\Support\Facades\Route;

Route::get('/notices', [NoticeController::class, 'index'])->name('notices.index');
Route::post('/notices', [NoticeController::class, 'store'])->name('notices.store')->middleware('can:management.settings');
Route::delete('/notices/{notice}', [NoticeController::class, 'destroy'])->name('notices.destroy')->middleware('can:management.settings');
