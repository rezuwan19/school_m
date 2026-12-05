<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Support\SchoolTime;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SettingsController extends Controller
{
    /** key => [label, default, help] */
    public const FIELDS = [
        'school.name' => ['School name', 'Demo High School', 'printed on ID cards and receipts'],
        'school.timezone' => ['Timezone', 'Asia/Dhaka', 'default Asia/Dhaka (UTC+06:00)'],
        'school.time_format' => ['Time format', '12h', '12h = AM / PM (e.g. 08:00 AM, 01:30 PM)'],
        'attendance.start_time' => ['School start time', '08:00', 'displayed & entered in 12-hour AM/PM'],
        'attendance.late_after_minutes' => ['Minutes after start counted as "late"', '10', 'scans within this many minutes of the start time count as present'],
        'attendance.checkout_after' => ['Check-out starts at', '12:00', 'before this time a second scan just says "already present"'],
        'attendance.min_gap_seconds' => ['Ignore duplicate scans (seconds)', '60', ''],
        'fees.late_fee_type' => ['Late fee type (monthly tuition only)', 'none', 'none = no late fee, flat = one time, per_day = for every late day'],
        'fees.late_fee_amount' => ['Late fee amount (taka)', '0', 'flat: the one-time amount; per_day: the amount per day'],
        'fees.late_grace_days' => ['Grace days', '0', 'days after the due date before the late fee starts'],
        'fees.late_fee_cap' => ['Late fee maximum (0 = no limit)', '0', ''],
        'fees.monthly_due_day' => ['Monthly tuition due day (1-28)', '10', 'default due date when generating monthly invoices'],
        'fees.admission_due_days' => ['Admission invoices due after (days)', '7', 'admission fee and session charge are due this many days after the admission date'],
        'telegram.bot_token' => ['Telegram Bot Token (shared)', '', 'BotFather token shared for both Principal/Headmaster alerts and School Notice Group'],
        'telegram.principal_chat_id' => ['Principal / Headmaster Alert Chat ID', '', 'Telegram chat/group ID for student attendance, teacher sign-in, and daily absent alerts (comma-separated for multiple)'],
        'telegram.notice_chat_id' => ['School Notice Group Chat ID', '', 'Telegram group/channel ID where published school notices are sent'],
    ];

    public function edit()
    {
        $values = [];
        foreach (self::FIELDS as $k => [, $d]) {
            $values[$k] = Setting::get($k, $d);
        }

        return view('settings', [
            'fields' => self::FIELDS,
            'values' => $values,
            'timezones' => SchoolTime::TIMEZONES,
            'timeFormats' => SchoolTime::FORMATS,
        ]);
    }

    public function update(Request $r)
    {
        foreach (['attendance_start_time', 'attendance_checkout_after'] as $timeKey) {
            if ($r->filled($timeKey)) {
                $parsed = SchoolTime::to24h((string) $r->input($timeKey));
                if ($parsed !== null) {
                    $r->merge([$timeKey => $parsed]);
                }
            }
        }

        $r->validate([
            'school_timezone' => ['nullable', Rule::in(array_keys(SchoolTime::TIMEZONES))],
            'school_time_format' => ['nullable', Rule::in(array_keys(SchoolTime::FORMATS))],
            'attendance_start_time' => ['nullable', 'regex:/^\d{2}:\d{2}$/'],
            'attendance_checkout_after' => ['nullable', 'regex:/^\d{2}:\d{2}$/'],
            'fees_late_fee_type' => 'nullable|in:none,flat,per_day',
            'fees_late_fee_amount' => 'nullable|numeric|min:0',
            'fees_late_grace_days' => 'nullable|integer|min:0|max:365',
            'fees_late_fee_cap' => 'nullable|numeric|min:0',
            'fees_monthly_due_day' => 'nullable|integer|min:1|max:28',
            'fees_admission_due_days' => 'nullable|integer|min:0|max:365',
            'telegram_bot_token' => 'nullable|string|max:200',
            'telegram_principal_chat_id' => 'nullable|string|max:200',
            'telegram_notice_chat_id' => 'nullable|string|max:200',
        ]);

        foreach (array_keys(self::FIELDS) as $k) {
            $input = str_replace('.', '_', $k);
            if ($r->has($input)) {
                Setting::put($k, (string) $r->input($input));
            }
        }

        $tz = SchoolTime::timezone();
        config(['app.timezone' => $tz]);
        date_default_timezone_set($tz);

        return back()->with('status', 'Settings saved (' . $tz . ', ' . (SchoolTime::is12Hour() ? '12h AM/PM' : '24h') . ').');
    }
}
