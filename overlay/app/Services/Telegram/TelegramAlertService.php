<?php

namespace App\Services\Telegram;

use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\Enrollment;
use App\Models\Notice;
use App\Models\Section;
use App\Models\Setting;
use App\Models\Student;
use App\Models\Teacher;
use App\Services\Attendance\HolidayCalendar;
use App\Support\SchoolTime;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TelegramAlertService
{
    /** @var array<string, string> */
    public const REALTIME_SCOPES = [
        'both' => 'Both (Teachers & Students)',
        'teacher' => 'Teachers & Staff Only',
        'student' => 'Students Only',
        'none' => 'Off (Disable Real-Time Alerts)',
    ];

    /** @var array<string, string> */
    public const SUMMARY_SCOPES = [
        'both' => 'Both (Teachers & Students)',
        'teacher' => 'Teachers & Staff Only',
        'student' => 'Students Only',
    ];

    public function botToken(): string
    {
        return trim((string) Setting::get('telegram.bot_token', ''));
    }

    public function principalChatIds(): string
    {
        return trim((string) Setting::get('telegram.principal_chat_id', ''));
    }

    public function noticeChatIds(): string
    {
        return trim((string) Setting::get('telegram.notice_chat_id', ''));
    }

    public function realtimeScope(): string
    {
        $val = strtolower(trim((string) Setting::get('telegram.realtime_scope', 'both')));

        return array_key_exists($val, self::REALTIME_SCOPES) ? $val : 'both';
    }

    public function summaryScope(): string
    {
        $val = strtolower(trim((string) Setting::get('telegram.summary_scope', 'both')));

        return array_key_exists($val, self::SUMMARY_SCOPES) ? $val : 'both';
    }

    /**
     * Send a message to one or more comma-separated Telegram chat IDs using the shared bot token.
     *
     * @return array{sent: int, failed: int, errors: list<string>}
     */
    public function sendMessage(string $chatIdsRaw, string $text): array
    {
        $token = $this->botToken();
        $chatIds = array_values(array_filter(array_map('trim', preg_split('/[\s,]+/', $chatIdsRaw) ?: [])));

        if ($token === '' || $chatIds === []) {
            return ['sent' => 0, 'failed' => 0, 'errors' => ['Telegram bot token or chat ID is not configured.']];
        }

        if (mb_strlen($text) > 4000) {
            $text = mb_substr($text, 0, 3970) . "\n\n...(truncated)";
        }

        $sent = 0;
        $failed = 0;
        $errors = [];

        foreach ($chatIds as $chatId) {
            try {
                $resp = Http::timeout(5)->post("https://api.telegram.org/bot{$token}/sendMessage", [
                    'chat_id' => $chatId,
                    'text' => $text,
                    'parse_mode' => 'HTML',
                    'disable_web_page_preview' => true,
                ]);

                if ($resp->successful() && ($resp->json('ok') !== false)) {
                    $sent++;
                } else {
                    $failed++;
                    $desc = (string) ($resp->json('description') ?? ('HTTP ' . $resp->status()));
                    $errors[] = "Chat {$chatId}: {$desc}";
                    Log::warning('Telegram API error', ['chat_id' => $chatId, 'status' => $resp->status(), 'body' => $resp->body()]);
                }
            } catch (\Throwable $e) {
                $failed++;
                $errors[] = "Chat {$chatId}: {$e->getMessage()}";
                Log::warning('Telegram API request failed', ['chat_id' => $chatId, 'error' => $e->getMessage()]);
            }
        }

        return ['sent' => $sent, 'failed' => $failed, 'errors' => $errors];
    }

    /**
     * Real-time alert to Principal/Headmaster when a teacher signs in/out or a student checks in/out.
     */
    public function notifyAttendanceEvent(
        string $personType,
        string $name,
        string $uid,
        ?string $detail,
        string $action,
        string $status,
        string $time,
        ?string $date = null
    ): void {
        $chatIds = $this->principalChatIds();
        if ($this->botToken() === '' || $chatIds === '') {
            return;
        }

        $scope = $this->realtimeScope();
        if ($scope === 'none') {
            return;
        }
        if ($scope === 'teacher' && $personType !== 'teacher') {
            return;
        }
        if ($scope === 'student' && $personType !== 'student') {
            return;
        }

        $school = $this->esc(Setting::get('school.name', 'School'));
        $safeName = $this->esc($name);
        $safeUid = $this->esc($uid);
        $safeDetail = $detail ? $this->esc($detail) : '-';
        $dateLabel = $this->esc($this->formatDateLabel($date));
        $safeTime = $this->esc(SchoolTime::fmt($time));

        if ($personType === 'teacher') {
            $heading = $action === 'check_out' ? '🏫 Teacher Check-Out' : '👨‍🏫 Teacher Sign-In Alert';
            $statusLabel = $action === 'check_out' ? 'Checked Out' : ($status === 'late' ? 'Late' : 'Present');
            $msg = "<b>{$heading}</b> ({$school})\n"
                . "<b>Teacher:</b> {$safeName} (<code>{$safeUid}</code>)\n"
                . "<b>Role:</b> {$safeDetail}\n"
                . "<b>Status:</b> {$statusLabel}\n"
                . "<b>Date:</b> {$dateLabel}\n"
                . "<b>Time:</b> {$safeTime}";
        } else {
            $heading = $action === 'check_out' ? '🎒 Student Check-Out' : '🎓 Student Attendance Alert';
            $statusLabel = $action === 'check_out' ? 'Checked Out' : ($status === 'late' ? 'Late' : 'Present');
            $msg = "<b>{$heading}</b> ({$school})\n"
                . "<b>Student:</b> {$safeName} (<code>{$safeUid}</code>)\n"
                . "<b>Class:</b> {$safeDetail}\n"
                . "<b>Status:</b> {$statusLabel}\n"
                . "<b>Date:</b> {$dateLabel}\n"
                . "<b>Time:</b> {$safeTime}";
        }

        $this->sendMessage($chatIds, $msg);
    }

    /**
     * Personal real-time Check-In / Check-Out confirmation sent directly to a teacher's own Telegram Chat ID.
     */
    public function notifyPersonalTeacherAttendance(
        Teacher $teacher,
        string $action,
        string $status,
        string $time,
        ?string $date = null
    ): void {
        $chatId = trim((string) ($teacher->telegram_chat_id ?? ''));
        if ($this->botToken() === '' || $chatId === '') {
            return;
        }

        $school = $this->esc(Setting::get('school.name', 'School'));
        $name = $this->esc($teacher->user?->name ?? $teacher->employee_no ?? $teacher->uid);
        $uid = $this->esc((string) $teacher->uid);
        $dateStr = $this->esc($this->formatDateLabel($date));
        $safeTime = $this->esc(SchoolTime::fmt($time));

        if ($action === 'check_out') {
            $msg = "👋 <b>Check-Out Confirmed</b> ({$school})\n"
                . "<b>Teacher:</b> {$name} (<code>{$uid}</code>)\n"
                . "<b>Date:</b> {$dateStr}\n"
                . "<b>Check-Out Time:</b> {$safeTime}";
        } else {
            $statusLabel = $status === 'late' ? 'Late' : 'Present';
            $emoji = $status === 'late' ? '⏰' : '✅';
            $msg = "{$emoji} <b>Check-In Confirmed</b> ({$school})\n"
                . "<b>Teacher:</b> {$name} (<code>{$uid}</code>)\n"
                . "<b>Date:</b> {$dateStr}\n"
                . "<b>Check-In Time:</b> {$safeTime}\n"
                . "<b>Status:</b> {$statusLabel}";
        }

        $this->sendMessage($chatId, $msg);
    }

    /**
     * Publish a school notice to the configured Telegram Notice Group.
     *
     * @return array{sent: int, failed: int, errors: list<string>}
     */
    public function publishNotice(Notice $notice): array
    {
        $school = $this->esc(Setting::get('school.name', 'School'));
        $title = $this->esc($notice->title);
        $date = $this->esc($this->formatDateLabel($notice->published_on?->toDateString()));
        $time = $this->esc(SchoolTime::fmt(now()));
        $body = $this->esc($notice->body);

        $msg = "📢 <b>{$school} — Notice</b>\n"
            . "<b>{$title}</b>\n"
            . "<i>Date &amp; Time: {$date}, {$time}</i>\n\n"
            . $body;

        return $this->sendMessage($this->noticeChatIds(), $msg);
    }

    /**
     * Build the end-of-day attendance summary, class-wise breakdown, absent list, and teacher sign-in report.
     *
     * @return array{text: string, stats: array<string, mixed>}
     */
    public function buildDailySummary(?string $date = null, ?string $scope = null): array
    {
        $date ??= today()->toDateString();
        $resolvedScope = ($scope !== null && array_key_exists($scope, self::SUMMARY_SCOPES))
            ? $scope
            : $this->summaryScope();
        $includeTeachers = in_array($resolvedScope, ['both', 'teacher'], true);
        $includeStudents = in_array($resolvedScope, ['both', 'student'], true);

        $school = Setting::get('school.name', 'School');
        $holiday = (new HolidayCalendar())->forDate($date);
        $year = AcademicYear::current();

        $activeTeachers = Teacher::attendanceTracked()->with('user')->where('status', 'active')->get();
        $teacherRecs = Attendance::query()
            ->where('person_type', 'teacher')
            ->whereDate('attendance_date', $date)
            ->get()
            ->keyBy('person_id');

        $teacherPresentList = [];
        $teacherAbsentList = [];
        foreach ($activeTeachers as $t) {
            $tName = $t->user->name ?? $t->employee_no ?? $t->uid;
            $rec = $teacherRecs->get($t->id);
            if ($rec && in_array($rec->status, ['present', 'late', 'half_day', 'incomplete_punch'], true)) {
                $teacherPresentList[] = [
                    'name' => $tName,
                    'uid' => $t->uid,
                    'time' => $rec->check_in_at ? SchoolTime::fmt($rec->check_in_at) : '-',
                    'status' => $rec->status,
                ];
            } elseif (! $rec || $rec->status === 'absent') {
                $teacherAbsentList[] = ['name' => $tName, 'uid' => $t->uid];
            }
        }

        $sections = Section::with('schoolClass')->get()->sortBy(fn ($s) => [$s->schoolClass->numeric_level, $s->name])->values();
        $studentRecs = Attendance::query()
            ->where('person_type', 'student')
            ->where('attendance_date', $date)
            ->get()
            ->keyBy('person_id');

        $classBreakdown = [];
        $absentStudents = [];
        $totalStudents = 0;
        $totalPresent = 0;
        $totalLate = 0;

        if ($year) {
            $enrollments = Enrollment::query()
                ->with('student')
                ->where('academic_year_id', $year->id)
                ->orderBy('roll_no')
                ->get()
                ->filter(fn ($e) => $e->student && $e->student->status === 'active')
                ->groupBy('section_id');

            foreach ($sections as $sec) {
                $secEnrollments = $enrollments->get($sec->id, collect());
                if ($secEnrollments->isEmpty()) {
                    continue;
                }
                $secTotal = $secEnrollments->count();
                $secPresent = 0;
                $secLate = 0;

                foreach ($secEnrollments as $enr) {
                    $rec = $studentRecs->get($enr->student_id);
                    if ($rec) {
                        if ($rec->status === 'late') {
                            $secLate++;
                        } else {
                            $secPresent++;
                        }
                    } else {
                        $absentStudents[] = [
                            'name' => $enr->student->name,
                            'roll' => $enr->roll_no,
                            'section' => $sec->label(),
                        ];
                    }
                }

                $secAttended = $secPresent + $secLate;
                $secAbsent = $holiday ? 0 : max(0, $secTotal - $secAttended);
                $pct = $secTotal > 0 ? (int) round(($secAttended / $secTotal) * 100) : 0;

                $classBreakdown[] = [
                    'label' => $sec->label(),
                    'total' => $secTotal,
                    'attended' => $secAttended,
                    'present' => $secPresent,
                    'late' => $secLate,
                    'absent' => $secAbsent,
                    'pct' => $pct,
                ];

                $totalStudents += $secTotal;
                $totalPresent += $secPresent;
                $totalLate += $secLate;
            }
        } else {
            $totalStudents = Student::where('status', 'active')->count();
            $totalPresent = $studentRecs->where('status', 'present')->count();
            $totalLate = $studentRecs->where('status', 'late')->count();
        }

        $totalAttended = $totalPresent + $totalLate;
        $totalAbsent = $holiday ? 0 : max(0, $totalStudents - $totalAttended);
        $overallPct = $totalStudents > 0 ? (int) round(($totalAttended / $totalStudents) * 100) : 0;

        $scopeLabel = self::SUMMARY_SCOPES[$resolvedScope] ?? 'Both (Teachers & Students)';
        $lines = [];
        $lines[] = "📊 <b>" . $this->esc($school) . " — Daily Attendance Report</b>";
        $lines[] = "<b>Scope:</b> " . $this->esc($scopeLabel);
        $lines[] = "<b>Date:</b> " . $this->esc($this->formatDateLabel($date)) . " (" . $date . ")";
        $lines[] = "<b>Report Time:</b> " . $this->esc(SchoolTime::fmt(now()));
        if ($holiday) {
            $lines[] = "🏖 <b>Holiday:</b> " . $this->esc($holiday['title']);
        }

        if ($includeStudents) {
            $lines[] = "";
            $lines[] = "<b>🎓 Students:</b> {$totalAttended}/{$totalStudents} ({$overallPct}%) | Present: {$totalPresent}, Late: {$totalLate}, Absent: {$totalAbsent}";

            if ($classBreakdown !== []) {
                $lines[] = "";
                $lines[] = "<b>Class-wise Attendance:</b>";
                foreach ($classBreakdown as $cb) {
                    $lines[] = "• " . $this->esc($cb['label']) . ": {$cb['attended']}/{$cb['total']} ({$cb['pct']}%) — Absent: {$cb['absent']}";
                }
            }
        }

        if ($includeTeachers) {
            $lines[] = "";
            $lines[] = "<b>👨‍🏫 Teachers Present (" . count($teacherPresentList) . "/" . $activeTeachers->count() . "):</b>";
            if ($teacherPresentList === []) {
                $lines[] = "• None";
            } else {
                foreach ($teacherPresentList as $tp) {
                    $tag = $tp['status'] === 'late' ? ' (Late)' : '';
                    $lines[] = "• " . $this->esc($tp['name']) . " — {$tp['time']}{$tag}";
                }
            }

            if (! $holiday && $teacherAbsentList !== []) {
                $lines[] = "";
                $lines[] = "<b>❌ Teachers Absent (" . count($teacherAbsentList) . "):</b>";
                foreach ($teacherAbsentList as $ta) {
                    $lines[] = "• " . $this->esc($ta['name']);
                }
            }
        }

        if ($includeStudents && ! $holiday && $absentStudents !== []) {
            $lines[] = "";
            $lines[] = "<b>❌ Absent Students (" . count($absentStudents) . "):</b>";
            $maxShow = 35;
            foreach (array_slice($absentStudents, 0, $maxShow) as $as) {
                $lines[] = "• " . $this->esc($as['name']) . " (" . $this->esc($as['section']) . ", Roll {$as['roll']})";
            }
            if (count($absentStudents) > $maxShow) {
                $lines[] = "• ...and " . (count($absentStudents) - $maxShow) . " more";
            }
        }

        return [
            'text' => implode("\n", $lines),
            'scope' => $resolvedScope,
            'stats' => [
                'date' => $date,
                'holiday' => $holiday,
                'students_total' => $totalStudents,
                'students_attended' => $totalAttended,
                'students_present' => $totalPresent,
                'students_late' => $totalLate,
                'students_absent' => $totalAbsent,
                'students_pct' => $overallPct,
                'class_breakdown' => $classBreakdown,
                'absent_students' => $absentStudents,
                'teachers_total' => $activeTeachers->count(),
                'teachers_present' => $teacherPresentList,
                'teachers_absent' => $teacherAbsentList,
            ],
        ];
    }

    /**
     * Send the daily attendance & absent summary to Principal / Headmaster chat IDs.
     *
     * @return array{sent: int, failed: int, errors: list<string>, stats: array<string, mixed>}
     */
    public function sendDailySummary(?string $date = null, ?string $scope = null): array
    {
        $summary = $this->buildDailySummary($date, $scope);
        $res = $this->sendMessage($this->principalChatIds(), $summary['text']);

        return $res + ['stats' => $summary['stats'], 'scope' => $summary['scope']];
    }

    /**
     * Send a test message to verify bot token + chat ID configuration.
     *
     * @return array{sent: int, failed: int, errors: list<string>}
     */
    public function sendTestAlert(string $target): array
    {
        $school = $this->esc(Setting::get('school.name', 'School'));
        $chatIds = $target === 'notice' ? $this->noticeChatIds() : $this->principalChatIds();
        $label = $target === 'notice' ? 'School Notice Group' : 'Principal / Headmaster Alert';

        return $this->sendMessage(
            $chatIds,
            "✅ <b>{$school}</b> — Telegram test successful for <b>{$label}</b> (" . SchoolTime::fmtDateTime(now()) . ")."
        );
    }

    private function formatDateLabel(?string $date = null): string
    {
        try {
            $dt = $date
                ? \Carbon\CarbonImmutable::parse($date, SchoolTime::timezone())
                : now()->setTimezone(SchoolTime::timezone());

            return $dt->format('d M Y (D)');
        } catch (\Throwable) {
            return $date ?: today()->toDateString();
        }
    }

    private function esc(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
