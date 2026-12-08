<?php

namespace App\Http\Controllers\Biometric;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\BiometricDevice;
use App\Models\BiometricRawLog;
use App\Models\Teacher;
use App\Services\Biometric\BiometricAttendanceProcessor;
use App\Services\Biometric\ZktecoPayloadParser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BiometricRawLogController extends Controller
{
    public function index(Request $request): View
    {
        $query = BiometricRawLog::query()
            ->with(['device', 'teacher.user', 'attendance'])
            ->orderByDesc('punched_at')
            ->orderByDesc('id');

        if ($request->filled('teacher_id')) {
            $query->where('teacher_id', (int) $request->query('teacher_id'));
        }
        if ($request->filled('device_user_id')) {
            $query->where('device_user_id', trim((string) $request->query('device_user_id')));
        }
        if ($request->filled('biometric_device_id')) {
            $query->where('biometric_device_id', (int) $request->query('biometric_device_id'));
        }
        if ($request->filled('from_date')) {
            $query->where('punched_at', '>=', (string) $request->query('from_date') . ' 00:00:00');
        }
        if ($request->filled('to_date')) {
            $query->where('punched_at', '<=', (string) $request->query('to_date') . ' 23:59:59');
        }
        if ($request->filled('punch_state')) {
            $query->where('punch_state', (string) $request->query('punch_state'));
        }
        if ($request->filled('processing_status')) {
            $query->where('processing_status', (string) $request->query('processing_status'));
        }

        $logs = $query->paginate(40)->withQueryString();

        $devices = BiometricDevice::query()->orderBy('name')->get();
        $teachers = Teacher::query()
            ->with('user')
            ->where('is_active', true)
            ->where('status', 'active')
            ->orderBy('employee_no')
            ->get();

        return view('biometric.raw-logs', [
            'logs' => $logs,
            'devices' => $devices,
            'teachers' => $teachers,
            'filters' => $request->only([
                'teacher_id',
                'device_user_id',
                'biometric_device_id',
                'from_date',
                'to_date',
                'punch_state',
                'processing_status',
            ]),
            'stateLabels' => [
                '0' => '0 · Check-In',
                '1' => '1 · Check-Out',
                '2' => '2 · Break-Out',
                '3' => '3 · Break-In',
                '4' => '4 · Overtime-In',
                '5' => '5 · Overtime-Out',
            ],
            'statusOptions' => [
                'processed' => 'Processed',
                'pending' => 'Pending',
                'unmapped_user' => 'Unmapped User',
                'duplicate' => 'Duplicate',
                'error' => 'Error',
            ],
            'parserClass' => ZktecoPayloadParser::class,
        ]);
    }

    public function recalculate(Request $request, BiometricAttendanceProcessor $processor): RedirectResponse
    {
        $v = $request->validate([
            'from_date' => ['required', 'date'],
            'to_date' => ['required', 'date', 'after_or_equal:from_date'],
            'teacher_id' => ['nullable', 'integer', 'exists:teachers,id'],
            'force' => ['nullable', 'boolean'],
        ]);

        $force = $request->boolean('force', false);
        $fromDate = date('Y-m-d', strtotime($v['from_date']));
        $toDate = date('Y-m-d', strtotime($v['to_date']));

        $teachers = ! empty($v['teacher_id'])
            ? Teacher::query()->with('attendanceShift')->where('id', (int) $v['teacher_id'])->get()
            : Teacher::query()->with('attendanceShift')->where('is_active', true)->where('status', 'active')->get();

        $daysRecalculated = 0;
        foreach ($teachers as $teacher) {
            $daysRecalculated += $processor->recalculateForTeacherRange($teacher, $fromDate, $toDate, $force);
        }

        AuditLog::record(
            'biometric_attendance.recalculated',
            null,
            null,
            [
                'from_date' => $fromDate,
                'to_date' => $toDate,
                'teacher_id' => $v['teacher_id'] ?? null,
                'force' => $force,
                'recalculated_teacher_days' => $daysRecalculated,
            ],
            $request->user()?->id,
            $request->ip(),
            "Recalculated biometric attendance ({$fromDate} to {$toDate}): {$daysRecalculated} teacher-day(s)" . ($force ? ' [FORCED]' : '')
        );

        return back()->with('status', "Recalculated {$daysRecalculated} teacher-day attendance record(s) from {$fromDate} to {$toDate}" . ($force ? ' (manual overrides overwritten).' : ' (manual overrides preserved).'));
    }
}
