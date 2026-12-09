<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Services\Biometric\AttendanceRuleResolver;
use App\Support\ReceiptConfig;
use App\Support\SchoolTime;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SettingsController extends Controller
{
    /** key => [label, default, help] */
    public const FIELDS = [
        'school.name' => ['School name', 'Demo High School', 'printed on ID cards and receipts'],
        'school.address' => ['School address / location', 'Amtoli, Barguna', 'printed on receipts and slips'],
        'school.phone' => ['School contact phone', '', 'printed on receipts'],
        'school.timezone' => ['Timezone', 'Asia/Dhaka', 'default Asia/Dhaka (UTC+06:00)'],
        'school.time_format' => ['Time format', '12h', '12h = AM / PM (e.g. 08:00 AM, 01:30 PM)'],
        'attendance.start_time' => ['School start time', '09:00', 'must arrive on or before this time (+ grace minutes)'],
        'attendance.end_time' => ['School closing / end time', '16:00', 'perfect departure time; leaving earlier triggers Early Leave'],
        'attendance.late_after_minutes' => ['Minutes after start counted as "late"', '10', 'scans within this many minutes of the start time count as present'],
        'attendance.checkout_min_minutes' => ['Check-out cooldown after check-in (minutes)', '20', 're-scanning within this many minutes says "already present"; after this, scans record/update check-out (last scan wins)'],
        'attendance.checkout_after' => ['Legacy check-out time (only used if cooldown = 0)', '12:00', 'leave cooldown > 0 to allow emergency early check-out anytime'],
        'attendance.min_gap_seconds' => ['Ignore duplicate scans (seconds)', '60', ''],
        'attendance.early_leave_minutes' => ['Early leave threshold (minutes before shift end)', '15', 'global Tier-3 fallback when shift leaves it blank'],
        'attendance.absent_cutoff_time' => ['Absent cutoff time', '12:00', 'teachers with no attendance after this time are finalized as absent'],
        'attendance.min_punches' => ['Minimum punches per day', '2', '2 = requires both check-in and check-out (missing check-out marked incomplete)'],
        'attendance.half_day_minutes' => ['Half-day threshold (worked minutes, 0 = disabled)', '0', 'worked duration below this marks half_day'],
        'attendance.calculation_method' => ['Biometric calculation method', 'punch_state_first_in_last_out', 'punch_state_first_in_last_out (recommended) or first_in_last_out'],
        'attendance.device_offline_minutes' => ['Biometric device offline threshold (minutes)', '10', 'device marked Offline if no heartbeat within this window'],
        'fees.late_fee_type' => ['Late fee type (monthly tuition only)', 'none', 'none = no late fee, flat = one time, per_day = for every late day'],
        'fees.late_fee_amount' => ['Late fee amount (taka)', '0', 'flat: the one-time amount; per_day: the amount per day'],
        'fees.late_grace_days' => ['Grace days', '0', 'days after the due date before the late fee starts'],
        'fees.late_fee_cap' => ['Late fee maximum (0 = no limit)', '0', ''],
        'fees.monthly_due_day' => ['Monthly tuition due day (1-28)', '10', 'default due date when generating monthly invoices'],
        'fees.admission_due_days' => ['Admission invoices due after (days)', '7', 'admission fee and session charge are due this many days after the admission date'],
        'fees.bkash_account' => ['bKash receiving number', '', 'default bKash account suggested during fee collection'],
        'fees.nagad_account' => ['Nagad receiving number', '', 'default Nagad account suggested during fee collection'],
        'fees.rocket_account' => ['Rocket receiving number', '', 'default Rocket account suggested during fee collection'],
        'fees.bank_account' => ['Bank name & A/C number', '', 'default Bank account suggested during fee collection'],
        'receipt.domain' => ['Money receipt verification domain', '', 'e.g. https://school.edu.bd (leave blank to use current host)'],
        'receipt.qr_direct_pdf' => ['QR code opens PDF directly', '0', '0 = open verification page with PDF download, 1 = open PDF directly'],
        'receipt.footer_note' => ['Receipt footer thank-you note', 'Computer generated official receipt — Thank you!', 'printed at the bottom of 80mm / PDF receipts'],
        'receipt.show_school_contact' => ['Show school address & phone on receipt', '1', ''],
        'receipt.show_student_bn' => ['Show student Bengali name on receipt', '1', ''],
        'receipt.show_admission_no' => ['Show admission no. on receipt', '1', ''],
        'receipt.show_academic_year' => ['Show academic year, group & shift on receipt', '1', ''],
        'receipt.show_parents' => ['Show father & mother names on receipt', '1', ''],
        'receipt.show_guardian_mobile' => ['Show guardian mobile on receipt', '1', ''],
        'receipt.show_overall_due' => ['Show overall student due on receipt', '1', ''],
        'receipt.show_payment_account' => ['Show payment method, account & TrxID on receipt', '1', ''],
        'receipt.show_receiver_details' => ['Show collected by (receiver name, role & ID) on receipt', '1', ''],
        'receipt.show_barcode' => ['Show Code-39 barcode on receipt', '1', ''],
        'receipt.show_qr' => ['Show verification QR code on receipt', '1', ''],
        'receipt.show_signatures' => ['Show guardian & receiver signature lines on receipt', '1', ''],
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
        foreach (ReceiptConfig::VISIBLE_FIELDS as $rk => $rMeta) {
            $values[$rk] = Setting::get($rk, $rMeta['default']);
        }

        return view('settings', [
            'fields' => self::FIELDS,
            'values' => $values,
            'timezones' => SchoolTime::TIMEZONES,
            'timeFormats' => SchoolTime::FORMATS,
            'academicYears' => AcademicYear::orderByDesc('starts_on')->get(),
            'receiptVisibleFields' => ReceiptConfig::VISIBLE_FIELDS,
            'receiptGroupedFields' => ReceiptConfig::groupedFields(),
            'receiptDomainPreview' => ReceiptConfig::verificationUrl('B000042', ReceiptConfig::qrDirectPdf()),
        ]);
    }

    public function storeAcademicYear(Request $r)
    {
        $v = $r->validate([
            'name' => ['required', 'string', 'max:40', 'unique:academic_years,name'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after:starts_on'],
            'is_current' => ['nullable', 'boolean'],
        ]);

        $makeCurrent = $r->boolean('is_current', true) || ! AcademicYear::where('is_current', true)->exists();
        if ($makeCurrent) {
            AcademicYear::query()->update(['is_current' => false]);
        }

        $year = AcademicYear::create([
            'name' => trim($v['name']),
            'starts_on' => $v['starts_on'],
            'ends_on' => $v['ends_on'],
            'is_current' => $makeCurrent,
        ]);

        AuditLog::record(
            'academic_year.created',
            $year,
            null,
            [
                'name' => $year->name,
                'starts_on' => $v['starts_on'],
                'ends_on' => $v['ends_on'],
                'is_current' => $makeCurrent,
            ],
            $r->user()?->id,
            $r->ip(),
            "Created Academic Year '{$year->name}'"
        );

        return back()->with('status', "Academic Year '{$year->name}' created" . ($makeCurrent ? ' and set as current.' : '.'));
    }

    public function setCurrentAcademicYear(AcademicYear $year)
    {
        $prev = AcademicYear::where('is_current', true)->first();
        AcademicYear::query()->update(['is_current' => false]);
        $year->update(['is_current' => true]);

        AuditLog::record(
            'academic_year.switched',
            $year,
            ['current_year' => $prev?->name],
            ['current_year' => $year->name],
            auth()->id(),
            request()?->ip(),
            "Switched current Academic Year to '{$year->name}'"
        );

        return back()->with('status', "Current Academic Year switched to '{$year->name}'.");
    }

    public function update(Request $r)
    {
        foreach (['attendance_start_time', 'attendance_end_time', 'attendance_checkout_after', 'attendance_absent_cutoff_time'] as $timeKey) {
            if ($r->filled($timeKey)) {
                $parsed = SchoolTime::to24h((string) $r->input($timeKey));
                if ($parsed !== null) {
                    $r->merge([$timeKey => $parsed]);
                }
            }
        }

        $r->validate([
            'school_address' => 'nullable|string|max:150',
            'school_phone' => 'nullable|string|max:150',
            'school_timezone' => ['nullable', Rule::in(array_keys(SchoolTime::TIMEZONES))],
            'school_time_format' => ['nullable', Rule::in(array_keys(SchoolTime::FORMATS))],
            'attendance_start_time' => ['nullable', 'regex:/^\d{2}:\d{2}$/'],
            'attendance_end_time' => ['nullable', 'regex:/^\d{2}:\d{2}$/'],
            'attendance_checkout_min_minutes' => 'nullable|integer|min:0|max:480',
            'attendance_checkout_after' => ['nullable', 'regex:/^\d{2}:\d{2}$/'],
            'attendance_early_leave_minutes' => 'nullable|integer|min:0|max:240',
            'attendance_absent_cutoff_time' => ['nullable', 'regex:/^\d{2}:\d{2}$/'],
            'attendance_min_punches' => 'nullable|integer|min:1|max:10',
            'attendance_half_day_minutes' => 'nullable|integer|min:0|max:720',
            'attendance_calculation_method' => ['nullable', Rule::in([
                AttendanceRuleResolver::METHOD_PUNCH_STATE,
                AttendanceRuleResolver::METHOD_FIRST_IN_LAST_OUT,
            ])],
            'attendance_device_offline_minutes' => 'nullable|integer|min:1|max:1440',
            'fees_late_fee_type' => 'nullable|in:none,flat,per_day',
            'fees_late_fee_amount' => 'nullable|numeric|min:0',
            'fees_late_grace_days' => 'nullable|integer|min:0|max:365',
            'fees_late_fee_cap' => 'nullable|numeric|min:0',
            'fees_monthly_due_day' => 'nullable|integer|min:1|max:28',
            'fees_admission_due_days' => 'nullable|integer|min:0|max:365',
            'fees_bkash_account' => 'nullable|string|max:150',
            'fees_nagad_account' => 'nullable|string|max:150',
            'fees_rocket_account' => 'nullable|string|max:150',
            'fees_bank_account' => 'nullable|string|max:150',
            'receipt_domain' => 'nullable|string|max:200',
            'receipt_qr_direct_pdf' => 'nullable|in:0,1',
            'receipt_footer_note' => 'nullable|string|max:200',
            'telegram_bot_token' => 'nullable|string|max:200',
            'telegram_principal_chat_id' => 'nullable|string|max:200',
            'telegram_notice_chat_id' => 'nullable|string|max:200',
        ]);

        $allSaveFields = [];
        foreach (self::FIELDS as $k => [, $defaultVal]) {
            $allSaveFields[$k] = $defaultVal;
        }
        foreach (ReceiptConfig::VISIBLE_FIELDS as $rk => $rMeta) {
            $allSaveFields[$rk] = $rMeta['default'];
        }

        $oldDiff = [];
        $newDiff = [];
        foreach ($allSaveFields as $k => $defaultVal) {
            $input = str_replace('.', '_', $k);
            if ($r->has($input)) {
                $beforeVal = (string) Setting::get($k, $defaultVal);
                $afterVal = (string) $r->input($input);
                if ($k === 'receipt.domain' && trim($afterVal) !== '') {
                    $cleanDom = trim($afterVal);
                    if (! preg_match('#^https?://#i', $cleanDom)) {
                        $cleanDom = 'https://' . ltrim($cleanDom, '/');
                    }
                    $afterVal = rtrim($cleanDom, '/');
                }
                if ($beforeVal !== $afterVal) {
                    $oldDiff[$k] = $beforeVal;
                    $newDiff[$k] = $afterVal;
                }
                Setting::put($k, $afterVal);
            }
        }

        AuditLog::record(
            'settings.updated',
            null,
            $oldDiff !== [] ? $oldDiff : null,
            $newDiff !== [] ? $newDiff : ['note' => 'Saved without value changes'],
            $r->user()?->id,
            $r->ip(),
            $newDiff !== [] ? ('Updated settings: ' . implode(', ', array_keys($newDiff))) : 'Saved school settings'
        );

        $tz = SchoolTime::timezone();
        config(['app.timezone' => $tz]);
        date_default_timezone_set($tz);

        return back()->with('status', 'Settings saved (' . $tz . ', ' . (SchoolTime::is12Hour() ? '12h AM/PM' : '24h') . ').');
    }
}
