<?php

namespace App\Services\Attendance;

use App\Models\Attendance;
use App\Models\Enrollment;
use App\Models\Setting;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use App\Services\Identity\UidGenerator;
use App\Services\Telegram\TelegramAlertService;
use App\Support\SchoolTime;
use DateTimeImmutable;

class AttendanceService
{
    public static function resolver(?string $personType = null): AttendanceResolver
    {
        $startTime = Setting::get('attendance.start_time', '08:00');
        if ($personType === 'teacher') {
            $teacherStart = trim((string) Setting::get('attendance.teacher_start_time', ''));
            if ($teacherStart !== '') {
                $startTime = $teacherStart;
            }
        }

        return new AttendanceResolver(
            $startTime,
            (int) Setting::get('attendance.late_after_minutes', '10'),
            (int) Setting::get('attendance.min_gap_seconds', '60'),
            Setting::get('attendance.checkout_after', '12:00'),
            max(0, (int) Setting::get('attendance.checkout_min_minutes', '20')),
        );
    }

    /**
     * বারকোড স্ক্যান: আইডি থেকে ব্যক্তি খুঁজে আজকের উপস্থিতি লেখে।
     *
     * @return array{ok: bool, level: string, message: string, name: ?string, uid: ?string, detail: ?string, time: ?string}
     */
    public function scan(string $input, ?int $by = null, ?DateTimeImmutable $now = null): array
    {
        $now ??= new DateTimeImmutable('now');
        $parsed = UidGenerator::parse($input);
        if (! $parsed) {
            return $this->fail('error', 'Invalid ID: ' . UidGenerator::normalize($input));
        }

        if ($parsed['type'] === 'student') {
            $p = Student::query()->with('documents')->where('uid', $parsed['uid'])->first();
            $active = $p && $p->status === 'active';
            $e = $p ? $p->currentEnrollment() : null;
            $detail = $e ? $e->label() . ' · ' . $e->academicYear->name : null;
            $photoDoc = $p?->photoDocument();
            $photoUrl = $photoDoc ? route('students.documents.show', [$p->uid, $photoDoc->id]) : null;
        } else {
            $p = Teacher::query()->with(['user', 'documents'])->where('uid', $parsed['uid'])->first();
            $active = $p && $p->status === 'active';
            $detail = $p?->designation ?? 'Teacher';
            $photoDoc = $p?->photoDocument();
            $photoUrl = $photoDoc ? route('teachers.documents.show', [$p->uid, $photoDoc->id]) : null;
        }
        if (! $p) {
            return $this->fail('error', 'Unknown ID - this ID is not in the system: ' . $parsed['uid']);
        }
        $name = $parsed['type'] === 'student' ? $p->name : ($p->user->name ?? $p->employee_no);
        if (! $active) {
            return $this->fail('error', 'This person is no longer active (Left): ' . $name, $name, $p->uid, $detail, $photoUrl);
        }
        if ($parsed['type'] === 'teacher' && $p->isAttendanceExempt()) {
            return $this->fail('warning', 'Attendance tracking is not required for dedicated scanner/kiosk accounts: ' . $name, $name, $p->uid, $detail, $photoUrl);
        }

        if ($by !== null) {
            $actor = User::with('roles', 'teacher')->find($by);
            if ($actor) {
                $deny = $this->authorizationError($actor, $parsed['type'], $p);
                if ($deny !== null) {
                    return $this->fail('error', $deny, $name, $p->uid, $detail, $photoUrl);
                }
            }
        }

        $date = $now->format('Y-m-d');
        $rec = Attendance::query()->where('person_type', $parsed['type'])->where('person_id', $p->id)->whereDate('attendance_date', $date)->first();
        $d = self::resolver($parsed['type'])->decide(
            ($rec && $rec->check_in_at)
                ? ['check_in_at' => $rec->check_in_at->format('Y-m-d H:i:s'), 'check_out_at' => $rec->check_out_at?->format('Y-m-d H:i:s')]
                : null,
            $now
        );
        $time = SchoolTime::fmt($now);

        switch ($d['action']) {
            case 'check_in':
                $inPayload = [
                    'check_in_at' => $now->format('Y-m-d H:i:s'),
                    'status' => $d['status'],
                    'source' => 'scan',
                    'scanned_by' => $by,
                    'is_late' => $d['status'] === 'late',
                    'is_incomplete_punch' => false,
                ];
                if ($rec) {
                    $rec->update($inPayload);
                } else {
                    Attendance::create(array_merge([
                        'person_type' => $parsed['type'],
                        'person_id' => $p->id,
                        'attendance_date' => $date,
                    ], $inPayload));
                }
                $late = $d['status'] === 'late';
                $tg = app(TelegramAlertService::class);
                $tg->notifyAttendanceEvent($parsed['type'], $name, $p->uid, $detail, 'check_in', $d['status'], $time, $date);
                if ($parsed['type'] === 'teacher' && $p instanceof Teacher) {
                    $tg->notifyPersonalTeacherAttendance($p, 'check_in', $d['status'], $time, $date);
                }

                return $this->ok($late ? 'warning' : 'success', ($late ? 'Late ' : 'Present ') . $time, $name, $p->uid, $detail, $time, $photoUrl);
            case 'check_out':
                $outPayload = [
                    'check_out_at' => $now->format('Y-m-d H:i:s'),
                    'is_incomplete_punch' => false,
                ];
                if ($rec->status === 'incomplete_punch' && $rec->check_in_at) {
                    $inCheck = self::resolver($parsed['type'])->decide(
                        null,
                        new DateTimeImmutable($rec->check_in_at->format('Y-m-d H:i:s'), $now->getTimezone())
                    );
                    $restoredStatus = $inCheck['status'] ?? 'present';
                    $outPayload['status'] = $restoredStatus;
                    $outPayload['is_late'] = $restoredStatus === 'late';
                }

                // Track early leave against configured school closing time (honoring weekly half-day closing time e.g. Saturday)
                $endTimeStr = trim((string) Setting::get('attendance.end_time', '16:00'));
                $halfDayWeekday = strtolower(trim((string) Setting::get('attendance.half_day_weekday', '')));
                $halfDayEnd = trim((string) Setting::get('attendance.half_day_end_time', ''));
                if ($halfDayWeekday !== '' && strtolower($now->format('D')) === $halfDayWeekday && preg_match('/^\d{2}:\d{2}$/', $halfDayEnd)) {
                    $endTimeStr = $halfDayEnd;
                }
                if (preg_match('/^\d{2}:\d{2}$/', $endTimeStr)) {
                    $earlyThreshold = max(0, (int) Setting::get('attendance.early_leave_minutes', '15'));
                    $endAt = new DateTimeImmutable($date . ' ' . $endTimeStr . ':00', $now->getTimezone());
                    $earlyCutoff = $endAt->modify("-{$earlyThreshold} minutes");
                    if ($now < $earlyCutoff) {
                        $outPayload['is_early_leave'] = true;
                        $outPayload['early_leave_minutes'] = max(1, (int) floor(($endAt->getTimestamp() - $now->getTimestamp()) / 60));
                    } else {
                        $outPayload['is_early_leave'] = false;
                        $outPayload['early_leave_minutes'] = 0;
                    }
                }

                $rec->update($outPayload);
                $tg = app(TelegramAlertService::class);
                $tg->notifyAttendanceEvent($parsed['type'], $name, $p->uid, $detail, 'check_out', 'present', $time, $date);
                if ($parsed['type'] === 'teacher' && $p instanceof Teacher) {
                    $tg->notifyPersonalTeacherAttendance($p, 'check_out', 'present', $time, $date);
                }

                return $this->ok('success', 'Check-out ' . $time, $name, $p->uid, $detail, $time, $photoUrl);
            case 'already_present':
                return $this->ok('warning', 'Already present today', $name, $p->uid, $detail, SchoolTime::fmt($rec->check_in_at), $photoUrl);
            default:
                return $this->ok('warning', 'Duplicate scan ignored', $name, $p->uid, $detail, $time, $photoUrl);
        }
    }

    /**
     * একটি সেকশনের একদিনের উপস্থিতি। যাদের স্ক্যান নেই তারা "absent"।
     *
     * @return list<array{enrollment: Enrollment, student: Student, status: string, check_in: ?string, check_out: ?string}>
     */
    public function sectionReport(int $sectionId, int $yearId, string $date): array
    {
        $enrollments = Enrollment::query()->with('student')
            ->where('section_id', $sectionId)->where('academic_year_id', $yearId)
            ->orderBy('roll_no')->get()
            ->filter(fn ($e) => $e->student && $e->student->status === 'active');

        $records = Attendance::query()->where('person_type', 'student')->where('attendance_date', $date)
            ->whereIn('person_id', $enrollments->pluck('student_id'))->get()->keyBy('person_id');

        $fallbackStatus = (new HolidayCalendar())->isHoliday($date) ? 'holiday' : 'absent';

        $rows = [];
        foreach ($enrollments as $e) {
            $r = $records->get($e->student_id);
            $rows[] = [
                'rec' => $r,
                'enrollment' => $e, 'student' => $e->student, 'status' => $r ? $r->status : $fallbackStatus,
                'check_in' => $r?->check_in_at?->format('H:i'), 'check_out' => $r?->check_out_at?->format('H:i'),
            ];
        }

        return $rows;
    }

    /**
     * ভিজ্যুয়াল অ্যাটেনডেন্স থেকে ম্যানুয়াল চেক-ইন বা চেক-আউট।
     */
    public function manualMark(string $personType, int $personId, string $date, ?int $by = null): string
    {
        $now = new DateTimeImmutable('now');
        $stamp = $date === $now->format('Y-m-d')
            ? $now->format('Y-m-d H:i:s')
            : $date . ' ' . Setting::get('attendance.start_time', '08:00') . ':00';

        $rec = Attendance::query()
            ->where('person_type', $personType)
            ->where('person_id', $personId)
            ->where('attendance_date', $date)
            ->first();

        if (! $rec || ! $rec->check_in_at) {
            $manualPayload = [
                'check_in_at' => $stamp,
                'status' => 'present',
                'source' => 'manual',
                'scanned_by' => $by,
                'is_incomplete_punch' => false,
                'is_manual_override' => true,
            ];
            if ($rec) {
                $rec->update($manualPayload);
            } else {
                Attendance::create(array_merge([
                    'person_type' => $personType,
                    'person_id' => $personId,
                    'attendance_date' => $date,
                ], $manualPayload));
            }
            $this->notifyManualEvent($personType, $personId, 'check_in', SchoolTime::fmt(substr($stamp, 11, 5)));

            return 'Marked present.';
        }

        if (! $rec->check_out_at) {
            $outTime = SchoolTime::fmt($now);
            $outPayload = [
                'check_out_at' => $now->format('Y-m-d H:i:s'),
                'is_incomplete_punch' => false,
            ];
            if ($rec->status === 'incomplete_punch') {
                $outPayload['status'] = $rec->is_late ? 'late' : 'present';
            }
            $rec->update($outPayload);
            $this->notifyManualEvent($personType, $personId, 'check_out', $outTime);

            return 'Checked out.';
        }

        return 'Already checked in and out for this date.';
    }

    private function notifyManualEvent(string $personType, int $personId, string $action, string $time): void
    {
        if ($personType === 'student') {
            $s = Student::find($personId);
            if (! $s) {
                return;
            }
            $e = $s->currentEnrollment();
            $detail = $e ? $e->label() . ' · ' . $e->academicYear->name : null;
            app(TelegramAlertService::class)->notifyAttendanceEvent('student', $s->name, $s->uid, $detail, $action, 'present', $time);

            return;
        }

        $t = Teacher::with('user')->find($personId);
        if (! $t) {
            return;
        }
        $name = $t->user->name ?? $t->employee_no ?? $t->uid;
        $tg = app(TelegramAlertService::class);
        $tg->notifyAttendanceEvent('teacher', $name, $t->uid, $t->designation ?? 'Teacher', $action, 'present', $time);
        $tg->notifyPersonalTeacherAttendance($t, $action, 'present', $time);
    }

    /**
     * বারকোড অ্যাটেনডেন্স স্ক্যানার অনুমোদন:
     * ১) সুপার অ্যাডমিন ও ডেডিকেটেড গেট স্ক্যানার (attendance_scanner) সবার অ্যাটেনডেন্স স্ক্যান করতে পারবেন।
     * ২) সুপার অ্যাডমিন যদি নির্দিষ্ট কোনো ইউজারকে সরাসরি attendance.scan পারমিশন দিয়ে স্ক্যানার হিসেবে নির্বাচিত করেন,
     *    তিনি গেটে স্ক্যান করতে পারবেন — তবে নিজের আইডি নিজে স্ক্যান করতে পারবেন না।
     * ৩) প্রিন্সিপাল ও হেডমাস্টার ম্যানুয়াল/ভিজ্যুয়াল অ্যাটেনডেন্স ও রিপোর্ট পরিচালনা করতে পারেন।
     * ৪) সাধারণ শিক্ষক কখনোই অন্য শিক্ষকের অ্যাটেনডেন্স নিতে পারবেন না; ম্যানুয়াল ক্লাস রিপোর্টে কেবল নিজের ক্লাস-টিচার সেকশনের
     *    শিক্ষার্থীদের উপস্থিতি দিতে পারবেন।
     */
    public function authorizationError(User $actor, string $targetType, Student|Teacher $target): ?string
    {
        if ($actor->hasAnyRole(['super_admin', 'attendance_scanner'])) {
            return null;
        }

        // Super Admin–selected individual scanner operator
        if ($actor->hasDirectPermission('attendance.scan')) {
            if ($targetType === 'teacher' && (int) $target->user_id === (int) $actor->id) {
                return 'You cannot scan your own attendance ID.';
            }

            return null;
        }

        if ($actor->hasAnyRole(['principal', 'head_teacher'])) {
            return null;
        }

        if ($targetType === 'teacher') {
            return 'Teachers cannot take attendance for other teachers.';
        }

        $teacher = $actor->teacher;
        if (! $teacher) {
            return 'You are not assigned as a Class Teacher and do not have permission to take attendance.';
        }

        if ($teacher->can_take_all_attendance) {
            return null;
        }

        $enrollment = $target->currentEnrollment();
        if ($enrollment && (int) $enrollment->section->class_teacher_id === (int) $teacher->id) {
            return null;
        }

        return 'You can only take attendance for students in your assigned Class Teacher section (ask Principal or Headmaster for permission).';
    }

    private function ok(string $level, string $message, ?string $name, ?string $uid, ?string $detail, ?string $time, ?string $photoUrl = null): array
    {
        return ['ok' => true, 'level' => $level, 'message' => $message, 'name' => $name, 'uid' => $uid, 'detail' => $detail, 'time' => $time, 'photo_url' => $photoUrl];
    }

    private function fail(string $level, string $message, ?string $name = null, ?string $uid = null, ?string $detail = null, ?string $photoUrl = null): array
    {
        return ['ok' => false, 'level' => $level, 'message' => $message, 'name' => $name, 'uid' => $uid, 'detail' => $detail, 'time' => null, 'photo_url' => $photoUrl];
    }
}
