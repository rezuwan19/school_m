<?php

use App\Http\Controllers\RoutineController;
use Illuminate\Support\Facades\Route;

Route::prefix('routines')->group(function () {
    Route::get('/', [RoutineController::class, 'index'])->name('routines.index');

    Route::post('/class', [RoutineController::class, 'storeClassSlot'])->name('routines.class.store');
    Route::post('/class/copy-day', [RoutineController::class, 'copyClassDay'])->name('routines.class.copy_day');
    Route::delete('/class/{slot}', [RoutineController::class, 'destroyClassSlot'])->name('routines.class.destroy');
    Route::get('/class/print', [RoutineController::class, 'printClass'])->name('routines.class.print');

    Route::post('/exam', [RoutineController::class, 'storeExamSlot'])->name('routines.exam.store');
    Route::delete('/exam/{slot}', [RoutineController::class, 'destroyExamSlot'])->name('routines.exam.destroy');
    Route::get('/exam/print', [RoutineController::class, 'printExam'])->name('routines.exam.print');

    Route::post('/holidays', [RoutineController::class, 'storeHolidayRange'])->name('routines.holidays.store');
    Route::post('/holidays/government', [RoutineController::class, 'loadGovernmentHolidays'])->name('routines.holidays.govt');
    Route::delete('/holidays/{holiday}', [RoutineController::class, 'destroyHoliday'])->name('routines.holidays.destroy');
    Route::get('/holidays/print', [RoutineController::class, 'printHolidays'])->name('routines.holidays.print');
});
