<?php

use App\Services\Telegram\TelegramAlertService;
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

Schedule::command('telegram:daily-summary')->dailyAt('17:00');
