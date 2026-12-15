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
        'school.name' => ['School Name / স্কুলের নাম', 'Demo High School', 'আইডি কার্ড ও মানি রিসিটে স্কুলের নাম দেখাবে (printed on ID cards and receipts)'],
        'school.address' => ['School Address / স্কুলের ঠিকানা', 'Amtoli, Barguna', 'মানি রিসিট ও স্লিপে ঠিকানা দেখাবে (printed on receipts and slips)'],
        'school.phone' => ['School Contact Phone / স্কুলের ফোন নম্বর', '', 'মানি রিসিটে যোগাযোগের নম্বর দেখাবে (printed on receipts)'],
        'school.timezone' => ['Timezone / সময় অঞ্চল', 'Asia/Dhaka', 'বাংলাদেশ স্ট্যান্ডার্ড টাইম Asia/Dhaka (UTC+06:00)'],
        'school.time_format' => ['Time Format / সময়ের ধরন', '12h', '12h = সকাল/বিকাল AM/PM (যেমন 08:45 AM, 04:00 PM)'],
        'attendance.start_time' => ['Class / Student Start Time / ক্লাস শুরুর সময় (শিক্ষার্থী)', '09:00', 'শিক্ষার্থীদের ক্লাস শুরুর সময় — এর পরে এলে Late হবে (default 09:00 AM)'],
        'attendance.teacher_start_time' => ['Teacher In Time / শিক্ষকদের আসার সময়', '08:45', 'শিক্ষকদের স্কুলে প্রবেশের নির্ধারিত সময় — এর আগে এলে Present, পরে এলে Late (default 08:45 AM)'],
        'attendance.end_time' => ['School Closing & Check-Out Time / স্কুল ছুটি ও চেক-আউট সময়', '16:00', 'ছুটির নির্ধারিত সময় (বিকাল ৪:০০ টা) — এর আগে বের হলে Early Leave দেখাবে'],
        'attendance.half_day_weekday' => ['Weekly Half-Day Weekday / সাপ্তাহিক অর্ধদিবস ছুটির দিন', 'sat', 'সপ্তাহের যে দিনে অর্ধদিবস ক্লাস হয় (যেমন শনিবার / Saturday; বন্ধ রাখতে None দিন)'],
        'attendance.half_day_end_time' => ['Half-Day Closing Time / অর্ধদিবস ছুটির সময়', '13:00', 'অর্ধদিবস ক্লাসের দিন (যেমন শনিবার) যে সময়ে স্কুল ছুটি ও চেক-আউট হবে (যেমন 01:00 PM)'],
        'attendance.late_after_minutes' => ['Late Grace Minutes / দেরি ছাড় (মিনিট)', '0', 'নির্ধারিত সময়ের পর কত মিনিট পর্যন্ত Present ধরা হবে (0 দিলে 08:45-এর পরেই Late হবে)'],
        'attendance.checkout_min_minutes' => ['Check-Out Cooldown (Minutes) / চেক-আউট অপেক্ষার সময় (মিনিট)', '20', 'ইন করার পর এই কয় মিনিটের মধ্যে আবার স্ক্যান করলে "Already present" দেখাবে; এর পরে যেকোনো স্ক্যান OUT হিসেবে গণ্য হবে (শেষ স্ক্যানটিই OUT)'],
        'attendance.checkout_after' => ['Legacy Check-Out Time / পুরোনো চেক-আউট সময় (শুধু cooldown = 0 হলে)', '12:00', 'cooldown > 0 থাকলে এটি প্রয়োজন নেই; জরুরি ছুটিতে যেকোনো সময় OUT করা যাবে'],
        'attendance.min_gap_seconds' => ['Ignore Duplicate Scans (Seconds) / ডুপ্লিকেট স্ক্যান বাদ (সেকেন্ড)', '60', 'একই কার্ড পরপর এত সেকেন্ডের ভেতর দুবার স্ক্যান হলে দ্বিতীয়টি উপেক্ষা করবে'],
        'attendance.early_leave_minutes' => ['Early Leave Threshold (Minutes) / আগে যাওয়ার সীমা (মিনিট)', '15', 'ছুটির সময়ের এত মিনিট আগে বের হলে Early Leave হিসেবে চিহ্নিত হবে'],
        'attendance.absent_cutoff_time' => ['Absent Cutoff Time / অনুপস্থিত ঘোষণার সময়', '12:00', 'এই সময়ের মধ্যে কোনো স্ক্যান না থাকলে সিস্টেম অটোমেটিক Absent দেখাবে'],
        'attendance.min_punches' => ['Minimum Punches Per Day / দিনে ন্যূনতম পাঞ্চ সংখ্যা', '2', '2 = ইন ও আউট দুটোই লাগবে (আউট না দিলে Incomplete দেখাবে)'],
        'attendance.half_day_minutes' => ['Half-Day Threshold (Minutes, 0 = Off) / হাফ-ডে সীমা (মিনিট)', '0', 'মোট কাজের সময় এর কম হলে Half Day হবে (0 রাখলে বন্ধ থাকবে)'],
        'attendance.calculation_method' => ['Biometric Calculation Method / বায়োমেট্রিক হিসাব পদ্ধতি', 'punch_state_first_in_last_out', 'প্রথম পাঞ্চ IN ও শেষ পাঞ্চ OUT হিসেবে গণনা করবে'],
        'attendance.device_offline_minutes' => ['Device Offline Threshold (Minutes) / ডিভাইস অফলাইন সময় (মিনিট)', '10', 'এত মিনিট হার্টবিট না পেলে বায়োমেট্রিক ডিভাইস Offline দেখাবে'],
        'fees.late_fee_type' => ['Late Fee Type / বিলম্ব ফি ধরন (মাসিক বেতন)', 'none', 'none = নেই, flat = এককালীন, per_day = প্রতিদিনের জন্য'],
        'fees.late_fee_amount' => ['Late Fee Amount (Taka) / বিলম্ব ফি পরিমাণ (টাকা)', '0', 'বিলম্ব ফি-এর টাকার পরিমাণ'],
        'fees.late_grace_days' => ['Fee Grace Days / বেতনের ছাড় (দিন)', '0', 'নির্ধারিত তারিখের পর কত দিন পর্যন্ত বিলম্ব ফি লাগবে না'],
        'fees.late_fee_cap' => ['Late Fee Maximum / সর্বোচ্চ বিলম্ব ফি (0 = সীমা নেই)', '0', 'সর্বোচ্চ কত টাকা পর্যন্ত বিলম্ব ফি নেওয়া যাবে'],
        'fees.monthly_due_day' => ['Monthly Tuition Due Day (1-28) / মাসিক বেতনের শেষ তারিখ', '10', 'প্রতি মাসের কোন তারিখের মধ্যে বেতন পরিশোধ করতে হবে'],
        'fees.admission_due_days' => ['Admission Due Days / ভর্তি ফি পরিশোধের সময়সীমা (দিন)', '7', 'ভর্তির কত দিনের মধ্যে ভর্তি ও সেশন ফি পরিশোধ করতে হবে'],
        'fees.bkash_account' => ['bKash Receiving Account / বিকাশ নম্বর', '', 'ফি কালেকশনে ডিফল্ট বিকাশ অ্যাকাউন্ট হিসেবে দেখাবে'],
        'fees.nagad_account' => ['Nagad Receiving Account / নগদ নম্বর', '', 'ফি কালেকশনে ডিফল্ট নগদ অ্যাকাউন্ট হিসেবে দেখাবে'],
        'fees.rocket_account' => ['Rocket Receiving Account / রকেট নম্বর', '', 'ফি কালেকশনে ডিফল্ট রকেট অ্যাকাউন্ট হিসেবে দেখাবে'],
        'fees.bank_account' => ['Bank Account / ব্যাংক অ্যাকাউন্ট তথ্য', '', 'ব্যাংকের নাম ও অ্যাকাউন্ট নম্বর'],
        'receipt.domain' => ['Receipt Verification Domain / রিসিট ভেরিফিকেশন ডোমেইন', '', 'যেমন https://ams.antbogura.com.bd (খালি রাখলে বর্তমান ডোমেইন নেবে)'],
        'receipt.qr_direct_pdf' => ['QR Opens PDF Directly / QR স্ক্যানে সরাসরি PDF', '0', '0 = ভেরিফিকেশন পেজ খুলবে, 1 = সরাসরি PDF ডাউনলোড হবে'],
        'receipt.footer_note' => ['Receipt Footer Note / রিসিটের নিচের বার্তা', 'Computer generated official receipt — Thank you!', 'রিসিটের নিচে প্রিন্ট হবে'],
        'telegram.bot_token' => ['Telegram Bot Token / টেলিগ্রাম বট টোকেন', '', 'BotFather থেকে পাওয়া টোকেন (অ্যালার্ট ও নোটিস গ্রুপের জন্য)'],
        'telegram.principal_chat_id' => ['Principal / Headmaster Chat ID / প্রিন্সিপাল টেলিগ্রাম চ্যাট আইডি', '', 'অ্যাটেনডেন্স ও অনুপস্থিত রিপোর্ট পাঠানোর চ্যাট আইডি (একাধিক হলে কমা দিন)'],
        'telegram.notice_chat_id' => ['School Notice Group Chat ID / স্কুল নোটিস গ্রুপ আইডি', '', 'পাবলিশ করা স্কুল নোটিস এই টেলিগ্রাম গ্রুপে যাবে'],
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
        foreach (['attendance_start_time', 'attendance_teacher_start_time', 'attendance_end_time', 'attendance_half_day_end_time', 'attendance_checkout_after', 'attendance_absent_cutoff_time'] as $timeKey) {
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
            'attendance_teacher_start_time' => ['nullable', 'regex:/^\d{2}:\d{2}$/'],
            'attendance_end_time' => ['nullable', 'regex:/^\d{2}:\d{2}$/'],
            'attendance_half_day_weekday' => ['nullable', Rule::in(['', 'sat', 'sun', 'mon', 'tue', 'wed', 'thu', 'fri'])],
            'attendance_half_day_end_time' => ['nullable', 'regex:/^\d{2}:\d{2}$/'],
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
