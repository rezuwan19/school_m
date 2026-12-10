<?php

use App\Models\Setting;
use App\Services\Biometric\BiometricAttendanceProcessor;
use App\Services\System\BackupService;
use App\Services\Telegram\TelegramAlertService;
use App\Support\SchoolTime;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('telegram:daily-summary {--date=}', function (TelegramAlertService $telegram) {
    $date = $this->option('date') ?: today()->toDateString();
    $res = $telegram->sendDailySummary($date);

    if ($res['sent'] > 0) {
        $this->info("Daily Telegram summary sent for {$date}.");
    } else {
        $this->warn('Daily Telegram summary not sent: ' . implode(' ', $res['errors']));
    }
})->purpose('Send end-of-day student & teacher attendance summary to Principal/Headmaster Telegram');

Artisan::command('attendance:finalize-daily {--date=}', function (BiometricAttendanceProcessor $processor) {
    $tz = SchoolTime::timezone();
    $date = $this->option('date') ?: CarbonImmutable::now($tz)->format('Y-m-d');
    $counts = $processor->finalizeDaily($date);

    $this->info(sprintf(
        'Finalized teacher attendance for %s: holiday=%d, leave=%d, incomplete_punch=%d, absent=%d, skipped_manual=%d',
        $date,
        $counts['holiday'],
        $counts['leave'],
        $counts['incomplete_punch'],
        $counts['absent'],
        $counts['skipped_manual']
    ));
})->purpose('Finalize daily teacher attendance statuses (holiday, leave, incomplete_punch, absent)');

Schedule::command('telegram:daily-summary')->dailyAt('17:00');

$finalizeTime = '12:05';
try {
    $cutoff = trim((string) Setting::get('attendance.absent_cutoff_time', '12:00'));
    if (preg_match('/^\d{2}:\d{2}$/', $cutoff)) {
        $finalizeTime = CarbonImmutable::createFromFormat('H:i', $cutoff, SchoolTime::timezone())
            ->addMinutes(5)
            ->format('H:i');
    }
} catch (\Throwable) {
    $finalizeTime = '12:05';
}

Schedule::command('attendance:finalize-daily')->dailyAt($finalizeTime);
Schedule::command('attendance:finalize-daily')->dailyAt('17:05');

Artisan::command('backup:database {--mode=full}', function (BackupService $backups) {
    $mode = (string) ($this->option('mode') ?: 'full');
    $created = $backups->createBackup($mode);
    $this->info("Backup created: {$created['name']} ({$created['size_human']})");
})->purpose('Create a complete backup ZIP (DB + files) and replace the previous backup');

Schedule::command('backup:database --mode=full')->dailyAt('02:00');
