<?php

use App\Http\Controllers\Biometric\AttendanceShiftController;
use App\Http\Controllers\Biometric\BiometricDeviceController;
use App\Http\Controllers\Biometric\BiometricMappingController;
use App\Http\Controllers\Biometric\BiometricRawLogController;
use App\Http\Controllers\Biometric\TeacherLeaveController;
use Illuminate\Support\Facades\Route;

// Biometric & Teacher Attendance Administration (ZKTeco SenseFace 2A)
Route::middleware('can:management.settings')->group(function () {
    // 1. Biometric Devices & Device Logs
    Route::get('/admin/biometric/devices', [BiometricDeviceController::class, 'index'])->name('admin.biometric.devices.index');
    Route::post('/admin/biometric/devices', [BiometricDeviceController::class, 'store'])->name('admin.biometric.devices.store');
    Route::put('/admin/biometric/devices/{device}', [BiometricDeviceController::class, 'update'])->name('admin.biometric.devices.update');
    Route::post('/admin/biometric/devices/{device}/toggle', [BiometricDeviceController::class, 'toggle'])->name('admin.biometric.devices.toggle');
    Route::post('/admin/biometric/devices/{device}/rotate-token', [BiometricDeviceController::class, 'rotateToken'])->name('admin.biometric.devices.rotate_token');

    // 2. Teacher Biometric PIN Mappings
    Route::get('/admin/biometric/mappings', [BiometricMappingController::class, 'index'])->name('admin.biometric.mappings.index');
    Route::post('/admin/biometric/mappings', [BiometricMappingController::class, 'store'])->name('admin.biometric.mappings.store');
    Route::delete('/admin/biometric/mappings/{mapping}', [BiometricMappingController::class, 'destroy'])->name('admin.biometric.mappings.destroy');

    // 3. Biometric Raw Logs & Recalculation
    Route::get('/admin/biometric/raw-logs', [BiometricRawLogController::class, 'index'])->name('admin.biometric.raw_logs.index');
    Route::post('/admin/biometric/raw-logs/recalculate', [BiometricRawLogController::class, 'recalculate'])->name('admin.biometric.raw_logs.recalculate');

    // 4. Attendance Shifts
    Route::get('/admin/attendance/shifts', [AttendanceShiftController::class, 'index'])->name('admin.attendance.shifts.index');
    Route::post('/admin/attendance/shifts', [AttendanceShiftController::class, 'store'])->name('admin.attendance.shifts.store');
    Route::put('/admin/attendance/shifts/{shift}', [AttendanceShiftController::class, 'update'])->name('admin.attendance.shifts.update');
    Route::delete('/admin/attendance/shifts/{shift}', [AttendanceShiftController::class, 'destroy'])->name('admin.attendance.shifts.destroy');
    Route::post('/admin/attendance/shifts/assign', [AttendanceShiftController::class, 'assignTeachers'])->name('admin.attendance.shifts.assign');

    // 5. Teacher Leaves
    Route::get('/admin/attendance/leaves', [TeacherLeaveController::class, 'index'])->name('admin.attendance.leaves.index');
    Route::post('/admin/attendance/leaves', [TeacherLeaveController::class, 'store'])->name('admin.attendance.leaves.store');
    Route::delete('/admin/attendance/leaves/{leave}', [TeacherLeaveController::class, 'destroy'])->name('admin.attendance.leaves.destroy');
});
