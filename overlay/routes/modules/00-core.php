<?php

use App\Http\Controllers\AccessController;
use App\Http\Controllers\AccountController;
use App\Http\Controllers\AdmitCardController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AttendancePrintController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\FeeController;
use App\Http\Controllers\IdCardController;
use App\Http\Controllers\ResultsController;
use App\Http\Controllers\ScanController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\StudentController;
use App\Http\Controllers\StudentDocumentController;
use App\Http\Controllers\StudentFieldConfigController;
use App\Http\Controllers\TeacherController;
use App\Http\Controllers\TeacherDocumentController;
use App\Http\Controllers\TeacherProfileRequestController;
use App\Http\Controllers\TelegramAlertController;
use App\Http\Controllers\UniversalSearchController;
use App\Http\Controllers\UpdateController;
use Illuminate\Support\Facades\Route;

// শিক্ষার্থী ও ডাইনামিক রেজিস্ট্রেশন কনফিগারেশন
Route::get('/students', [StudentController::class, 'index'])->name('students.index')->middleware('can:students.view');
Route::get('/students/field-config', [StudentFieldConfigController::class, 'index'])->name('students.field_config');
Route::post('/students/field-config', [StudentFieldConfigController::class, 'update'])->name('students.field_config.update');
Route::post('/students/field-config/copy', [StudentFieldConfigController::class, 'copy'])->name('students.field_config.copy');
Route::get('/students/field-config/{year}.json', [StudentFieldConfigController::class, 'json'])->name('students.field_config.json');
Route::get('/students/create', [StudentController::class, 'create'])->name('students.create')->middleware('can:students.create');
Route::post('/students', [StudentController::class, 'store'])->name('students.store')->middleware('can:students.create');
Route::get('/students/{student:uid}/edit', [StudentController::class, 'edit'])->name('students.edit')->middleware('can:students.update');
Route::put('/students/{student:uid}', [StudentController::class, 'update'])->name('students.update')->middleware('can:students.update');
Route::post('/students/{student:uid}/documents', [StudentDocumentController::class, 'store'])->name('students.documents.store');
Route::get('/students/{student:uid}/documents/{document}', [StudentDocumentController::class, 'show'])->name('students.documents.show');
Route::delete('/students/{student:uid}/documents/{document}', [StudentDocumentController::class, 'destroy'])->name('students.documents.destroy');
Route::post('/students/{student:uid}/documents/{document}/verify', [StudentDocumentController::class, 'verifyDocument'])->name('students.documents.verify');
Route::post('/students/{student:uid}/verify-registration', [StudentDocumentController::class, 'verifyRegistration'])->name('students.verify_registration');
Route::get('/students/{student:uid}', [StudentController::class, 'show'])->name('students.show')->middleware('can:students.view');
Route::post('/students/{student:uid}/enroll', [StudentController::class, 'enroll'])->name('students.enroll')->middleware('can:students.update');
Route::post('/students/{student:uid}/left', [StudentController::class, 'left'])->name('students.left')->middleware('can:students.update');
Route::post('/students/{student:uid}/readmit', [StudentController::class, 'readmit'])->name('students.readmit')->middleware('can:students.update');
Route::get('/students/{student:uid}/idcard', [IdCardController::class, 'student'])->name('students.idcard')->middleware('can:students.view');
Route::get('/idcards', [IdCardController::class, 'section'])->name('idcards.section')->middleware('can:students.view');
Route::get('/idcards/students', [IdCardController::class, 'studentsBulk'])->name('idcards.students.bulk')->middleware('can:students.view');

// টিচার
Route::get('/teachers/{teacher:uid}/documents/{document}', [TeacherDocumentController::class, 'show'])->name('teachers.documents.show');
Route::middleware('can:teachers.manage')->group(function () {
    Route::get('/teachers', [TeacherController::class, 'index'])->name('teachers.index');
    Route::get('/teachers/create', [TeacherController::class, 'create'])->name('teachers.create');
    Route::post('/teachers', [TeacherController::class, 'store'])->name('teachers.store');
    Route::post('/teachers/roles', [TeacherController::class, 'storeRole'])->name('teachers.roles.store');
    Route::post('/teachers/subjects', [TeacherController::class, 'storeSubject'])->name('teachers.subjects.store');
    Route::get('/teachers/{teacher:uid}', [TeacherController::class, 'show'])->name('teachers.show');
    Route::get('/teachers/{teacher:uid}/edit', [TeacherController::class, 'edit'])->name('teachers.edit');
    Route::put('/teachers/{teacher:uid}', [TeacherController::class, 'update'])->name('teachers.update');
    Route::post('/teachers/{teacher:uid}/documents', [TeacherDocumentController::class, 'store'])->name('teachers.documents.store');
    Route::delete('/teachers/{teacher:uid}/documents/{document}', [TeacherDocumentController::class, 'destroy'])->name('teachers.documents.destroy');
    Route::post('/teachers/{teacher:uid}/role', [TeacherController::class, 'setRole'])->name('teachers.role');
    Route::post('/teachers/{teacher:uid}/reset-password', [TeacherController::class, 'resetPassword'])->name('teachers.reset_password');
    Route::post('/teachers/{teacher:uid}/attendance-scope', [TeacherController::class, 'setAttendanceScope'])->name('teachers.attendance_scope');
    Route::post('/teachers/{teacher:uid}/scanner-access', [TeacherController::class, 'setScannerAccess'])->name('teachers.scanner_access');
    Route::post('/teachers/{teacher:uid}/attendance-print-access', [TeacherController::class, 'setAttendancePrintAccess'])->name('teachers.attendance_print_access');
    Route::post('/teachers/{teacher:uid}/head', [TeacherController::class, 'headSection'])->name('teachers.head');
    Route::post('/teachers/{teacher:uid}/assign', [TeacherController::class, 'assignSubject'])->name('teachers.assign');
    Route::delete('/teachers/{teacher:uid}/assign/{assignment}', [TeacherController::class, 'removeSubject'])->name('teachers.assign.remove');
    Route::post('/teachers/{teacher:uid}/left', [TeacherController::class, 'left'])->name('teachers.left');
    Route::post('/teachers/{teacher:uid}/readmit', [TeacherController::class, 'readmit'])->name('teachers.readmit');
    Route::get('/teachers/{teacher:uid}/idcard', [IdCardController::class, 'teacher'])->name('teachers.idcard');
    Route::get('/idcards/teachers', [IdCardController::class, 'teachersBulk'])->name('idcards.teachers.bulk');
});

// আইডি স্ক্যান
Route::get('/scan', [ScanController::class, 'index'])->name('scan')->middleware('can:scan.use');
Route::post('/scan', [ScanController::class, 'lookup'])->name('scan.lookup')->middleware('can:scan.use');
Route::get('/scan/{uid}', [ScanController::class, 'show'])->name('scan.show')->middleware('can:scan.use');

// ফি
Route::get('/fees', [FeeController::class, 'index'])->name('fees.index')->middleware('can:fees.invoice');
Route::post('/fees/bulk', [FeeController::class, 'bulk'])->name('fees.bulk')->middleware('can:fees.invoice');
Route::post('/fees/invoices', [FeeController::class, 'storeInvoice'])->name('fees.invoice')->middleware('can:fees.invoice');
Route::post('/fees/collect-batch', [FeeController::class, 'collectBatch'])->name('fees.collect_batch')->middleware('can:fees.collect');
Route::post('/fees/invoices/{invoice}/collect', [FeeController::class, 'collect'])->name('fees.collect')->middleware('can:fees.collect');
Route::post('/fees/invoices/{invoice}/waive', [FeeController::class, 'waive'])->name('fees.waive')->middleware('can:fees.waive');
Route::get('/receipts/{payment}', [FeeController::class, 'receipt'])->name('fees.receipt')->middleware('can:scan.use');
Route::get('/students/{student:uid}/fee-slip', [FeeController::class, 'printSlip'])->name('fees.slip')->middleware('can:scan.use');

// উপস্থিতি
Route::get('/attendance/scan', [AttendanceController::class, 'kiosk'])->name('attendance.kiosk')->middleware('can:attendance.scan');
Route::post('/attendance/scan', [AttendanceController::class, 'scan'])->name('attendance.scan')->middleware('can:attendance.scan');
Route::get('/my-attendance', [AttendanceController::class, 'myAttendance'])->name('attendance.mine');
Route::get('/attendance/teachers/monthly', [AttendanceController::class, 'monthlyTeachers'])->name('attendance.teachers.monthly');
Route::get('/attendance/print', [AttendancePrintController::class, 'index'])->name('attendance.print.index')->middleware('can:attendance.print');
Route::get('/attendance/print/sheet', [AttendancePrintController::class, 'sheet'])->name('attendance.print.sheet')->middleware('can:attendance.print');
Route::get('/attendance/print/pdf', [AttendancePrintController::class, 'pdf'])->name('attendance.print.pdf')->middleware('can:attendance.print');
Route::get('/attendance', [AttendanceController::class, 'report'])->name('attendance.report')->middleware('can:attendance.view');
Route::post('/attendance/mark-student', [AttendanceController::class, 'markStudent'])->name('attendance.student_mark')->middleware('can:attendance.view');
Route::get('/attendance/visual', [AttendanceController::class, 'visual'])->name('attendance.visual');
Route::post('/attendance/visual/mark', [AttendanceController::class, 'markVisual'])->name('attendance.visual.mark');
Route::post('/attendance/holidays/weekly', [AttendanceController::class, 'updateWeeklyHolidays'])->name('attendance.holidays.weekly');
Route::post('/attendance/holidays', [AttendanceController::class, 'storeHoliday'])->name('attendance.holidays.store');
Route::delete('/attendance/holidays/{holiday}', [AttendanceController::class, 'destroyHoliday'])->name('attendance.holidays.destroy');
Route::put('/attendance/records/{attendance}', [AttendanceController::class, 'updateRecord'])->name('attendance.records.update');
Route::delete('/attendance/records/{attendance}', [AttendanceController::class, 'destroyRecord'])->name('attendance.records.destroy');

// বিষয়ভিত্তিক রেজাল্ট ও নম্বর ইমপোর্ট
Route::middleware('can:results.marks')->prefix('results')->group(function () {
    Route::get('/', [ResultsController::class, 'index'])->name('results.index');
    Route::post('/exams', [ResultsController::class, 'storeExam'])->name('results.exams.store');
    Route::post('/marks', [ResultsController::class, 'saveMarks'])->name('results.marks.save');
    Route::post('/import', [ResultsController::class, 'importCsv'])->name('results.import');
    Route::get('/template', [ResultsController::class, 'templateCsv'])->name('results.template');
});

Route::get('/admit-cards', [AdmitCardController::class, 'index'])->name('admit_cards.index');
Route::get('/students/{student:uid}/admit-card/{exam}', [AdmitCardController::class, 'show'])->name('admit_cards.show');

Route::get('/account', [AccountController::class, 'edit'])->name('account.edit');
Route::post('/account/profile', [AccountController::class, 'updateProfile'])->name('account.profile');
Route::post('/account/password', [AccountController::class, 'updatePassword'])->name('account.password');

Route::get('/my-profile', [TeacherProfileRequestController::class, 'editOwn'])->name('my_profile.edit');
Route::post('/my-profile', [TeacherProfileRequestController::class, 'submitOwn'])->name('my_profile.submit');
Route::delete('/my-profile/pending', [TeacherProfileRequestController::class, 'cancelOwn'])->name('my_profile.cancel');
Route::get('/my-profile/requests/{profileRequest}/documents/{docType}', [TeacherProfileRequestController::class, 'previewStagedDocument'])->name('my_profile.request_doc');
Route::post('/my-profile/requests/{profileRequest}/review', [TeacherProfileRequestController::class, 'review'])->name('my_profile.review');

// সেটিংস ও আপডেট
Route::get('/settings', [SettingsController::class, 'edit'])->name('settings.edit')->middleware('can:management.settings');
Route::post('/settings', [SettingsController::class, 'update'])->name('settings.update')->middleware('can:management.settings');
Route::post('/settings/academic-years', [SettingsController::class, 'storeAcademicYear'])->name('settings.years.store')->middleware('can:management.settings');
Route::post('/settings/academic-years/{year}/current', [SettingsController::class, 'setCurrentAcademicYear'])->name('settings.years.current')->middleware('can:management.settings');
Route::get('/search', [UniversalSearchController::class, 'index'])->name('search.index');

Route::get('/alerts', [TelegramAlertController::class, 'index'])->name('alerts.index');
Route::post('/alerts/preferences', [TelegramAlertController::class, 'updatePreferences'])->name('alerts.preferences');
Route::post('/alerts/summary', [TelegramAlertController::class, 'sendSummary'])->name('alerts.send_summary');
Route::post('/alerts/test', [TelegramAlertController::class, 'sendTest'])->name('alerts.test');

Route::middleware('can:staff.manage')->group(function () {
    Route::get('/audit-logs', [AuditLogController::class, 'index'])->name('audit_logs.index');
    Route::get('/access', [AccessController::class, 'index'])->name('access.index');
    Route::post('/access', [AccessController::class, 'update'])->name('access.update');
    Route::post('/access/roles', [AccessController::class, 'storeRole'])->name('access.roles.store');
    Route::post('/access/principals', [AccessController::class, 'storePrincipal'])->name('access.principals.store');
    Route::post('/access/super-admins', [AccessController::class, 'storeSuperAdmin'])->name('access.super_admins.store');
    Route::post('/access/scanners', [AccessController::class, 'storeScanner'])->name('access.scanners.store');
    Route::post('/access/scanner-users', [AccessController::class, 'syncScannerUsers'])->name('access.scanner_users.sync');
    Route::post('/access/users/{user}/toggle', [AccessController::class, 'toggleLeadershipUser'])->name('access.users.toggle');
    Route::post('/access/users/{user}/reset-password', [AccessController::class, 'resetLeadershipPassword'])->name('access.users.reset_password');
    Route::get('/update', [UpdateController::class, 'index'])->name('update.index');
    Route::post('/update', [UpdateController::class, 'upload'])->name('update.upload');
    Route::get('/update/finish', [UpdateController::class, 'finish'])->name('update.finish');
    Route::post('/update/restore', [UpdateController::class, 'restore'])->name('update.restore');
});
