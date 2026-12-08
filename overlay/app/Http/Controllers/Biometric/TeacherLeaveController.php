<?php

namespace App\Http\Controllers\Biometric;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Teacher;
use App\Models\TeacherLeave;
use App\Services\Biometric\AttendanceRuleResolver;
use App\Services\Biometric\BiometricAttendanceProcessor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TeacherLeaveController extends Controller
{
    public const LEAVE_TYPES = [
        'casual' => 'Casual Leave',
        'sick' => 'Sick Leave',
        'earned' => 'Earned Leave',
        'maternity' => 'Maternity / Paternity Leave',
        'unpaid' => 'Unpaid Leave',
        'other' => 'Other Approved Leave',
    ];

    public function index(Request $request): View
    {
        $query = TeacherLeave::query()
            ->with(['teacher.user', 'approver'])
            ->orderByDesc('leave_date')
            ->orderByDesc('id');

        if ($request->filled('teacher_id')) {
            $query->where('teacher_id', (int) $request->query('teacher_id'));
        }
        if ($request->filled('month') && preg_match('/^\d{4}-\d{2}$/', (string) $request->query('month'))) {
            $month = (string) $request->query('month');
            $query->whereBetween('leave_date', ["{$month}-01", "{$month}-31"]);
        }

        $leaves = $query->paginate(30)->withQueryString();

        $teachers = Teacher::query()
            ->with('user')
            ->where('is_active', true)
            ->where('status', 'active')
            ->orderBy('employee_no')
            ->get();

        return view('biometric.leaves', [
            'leaves' => $leaves,
            'teachers' => $teachers,
            'leaveTypes' => self::LEAVE_TYPES,
            'filters' => $request->only(['teacher_id', 'month']),
        ]);
    }

    public function store(Request $request, AttendanceRuleResolver $rules): RedirectResponse
    {
        $v = $request->validate([
            'teacher_id' => ['required', 'integer', 'exists:teachers,id'],
            'leave_date' => ['required', 'date'],
            'leave_type' => ['required', Rule::in(array_keys(self::LEAVE_TYPES))],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $teacher = Teacher::query()->with('attendanceShift')->findOrFail((int) $v['teacher_id']);
        $dateStr = date('Y-m-d', strtotime($v['leave_date']));

        $exists = TeacherLeave::query()
            ->where('teacher_id', $teacher->id)
            ->whereDate('leave_date', $dateStr)
            ->exists();
        if ($exists) {
            return back()->withErrors([
                'leave_date' => "A leave record already exists for this teacher on {$dateStr}.",
            ])->withInput();
        }

        $leave = TeacherLeave::query()->create([
            'teacher_id' => $teacher->id,
            'leave_date' => $dateStr,
            'leave_type' => $v['leave_type'],
            'reason' => trim((string) ($v['reason'] ?? '')) ?: null,
            'approved_by' => $request->user()?->id,
        ]);

        // Automatically sync attendance status unless manual override is active
        $existingAtt = Attendance::query()
            ->where('person_type', 'teacher')
            ->where('person_id', $teacher->id)
            ->whereDate('attendance_date', $dateStr)
            ->first();

        $notice = "Leave recorded for {$dateStr}.";
        if ($existingAtt && ($existingAtt->is_manual_override || $existingAtt->source === 'manual')) {
            $notice .= ' Attendance record has an active manual override and was preserved.';
        } else {
            $rule = $rules->resolve($teacher, $dateStr);
            if (! $existingAtt) {
                Attendance::query()->create([
                    'person_type' => 'teacher',
                    'person_id' => $teacher->id,
                    'attendance_date' => $dateStr,
                    'check_in_at' => null,
                    'check_out_at' => null,
                    'status' => 'leave',
                    'source' => 'system',
                    'shift_id' => $rule['shift_id'],
                ]);
                $notice .= ' Attendance synced to leave.';
            } elseif (in_array($existingAtt->status, ['absent', 'holiday'], true)) {
                $existingAtt->update([
                    'status' => 'leave',
                    'source' => 'system',
                    'shift_id' => $rule['shift_id'],
                ]);
                $notice .= ' Attendance synced to leave.';
            }
        }

        AuditLog::record(
            'teacher_leave.created',
            $leave,
            null,
            ['teacher_id' => $teacher->id, 'leave_date' => $dateStr, 'leave_type' => $leave->leave_type],
            $request->user()?->id,
            $request->ip(),
            "Recorded {$leave->leave_type} leave for teacher #{$teacher->id} on {$dateStr}"
        );

        return back()->with('status', $notice);
    }

    public function destroy(Request $request, TeacherLeave $leave, BiometricAttendanceProcessor $processor): RedirectResponse
    {
        $teacher = $leave->teacher ?? Teacher::query()->with('attendanceShift')->find($leave->teacher_id);
        $dateStr = $leave->leave_date->toDateString();
        $before = [
            'teacher_id' => $leave->teacher_id,
            'leave_date' => $dateStr,
            'leave_type' => $leave->leave_type,
        ];

        $leave->delete();

        $notice = "Leave removed for {$dateStr}.";
        if ($teacher) {
            $existingAtt = Attendance::query()
                ->where('person_type', 'teacher')
                ->where('person_id', $teacher->id)
                ->whereDate('attendance_date', $dateStr)
                ->first();

            if ($existingAtt && ($existingAtt->is_manual_override || $existingAtt->source === 'manual')) {
                $notice .= ' Attendance record has an active manual override and was preserved.';
            } elseif ($existingAtt && $existingAtt->status === 'leave') {
                $existingAtt->delete();
                $processor->reEvaluateTeacherDate($teacher, $dateStr);
                $notice .= ' Attendance re-evaluated.';
            }
        }

        AuditLog::record(
            'teacher_leave.deleted',
            null,
            $before,
            null,
            $request->user()?->id,
            $request->ip(),
            "Deleted {$before['leave_type']} leave for teacher #{$before['teacher_id']} on {$dateStr}"
        );

        return back()->with('status', $notice);
    }
}
