<?php

namespace App\Http\Controllers\Biometric;

use App\Http\Controllers\Controller;
use App\Models\AttendanceShift;
use App\Models\AuditLog;
use App\Models\Teacher;
use App\Services\Biometric\AttendanceRuleResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AttendanceShiftController extends Controller
{
    public function index(): View
    {
        $shifts = AttendanceShift::query()
            ->withCount('teachers')
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get();

        $teachers = Teacher::query()
            ->with(['user', 'attendanceShift'])
            ->where('is_active', true)
            ->where('status', 'active')
            ->orderBy('employee_no')
            ->get();

        return view('biometric.shifts', [
            'shifts' => $shifts,
            'teachers' => $teachers,
            'methods' => [
                AttendanceRuleResolver::METHOD_PUNCH_STATE => 'Punch State + First-In / Last-Out (Recommended)',
                AttendanceRuleResolver::METHOD_FIRST_IN_LAST_OUT => 'First-In / Last-Out (Ignore Punch State)',
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateShift($request);

        $shift = DB::transaction(function () use ($data) {
            if ($data['is_default']) {
                AttendanceShift::query()->update(['is_default' => false]);
            }

            return AttendanceShift::query()->create($data);
        });

        AuditLog::record(
            'attendance_shift.created',
            $shift,
            null,
            $data,
            $request->user()?->id,
            $request->ip(),
            "Created attendance shift '{$shift->name}'"
        );

        return back()->with('status', "Attendance shift '{$shift->name}' created.");
    }

    public function update(Request $request, AttendanceShift $shift): RedirectResponse
    {
        $data = $this->validateShift($request);
        $before = $shift->only(array_keys($data));

        DB::transaction(function () use ($shift, $data) {
            if ($data['is_default']) {
                AttendanceShift::query()->where('id', '!=', $shift->id)->update(['is_default' => false]);
            }
            $shift->update($data);
        });

        AuditLog::record(
            'attendance_shift.updated',
            $shift,
            $before,
            $data,
            $request->user()?->id,
            $request->ip(),
            "Updated attendance shift '{$shift->name}'"
        );

        return back()->with('status', "Attendance shift '{$shift->name}' updated.");
    }

    public function destroy(Request $request, AttendanceShift $shift): RedirectResponse
    {
        $name = $shift->name;
        $shift->delete();

        AuditLog::record(
            'attendance_shift.deleted',
            null,
            ['name' => $name],
            null,
            $request->user()?->id,
            $request->ip(),
            "Deleted attendance shift '{$name}'"
        );

        return back()->with('status', "Attendance shift '{$name}' deleted.");
    }

    public function assignTeachers(Request $request): RedirectResponse
    {
        $v = $request->validate([
            'attendance_shift_id' => ['nullable', 'integer', 'exists:attendance_shifts,id'],
            'teacher_ids' => ['required', 'array', 'min:1'],
            'teacher_ids.*' => ['integer', 'exists:teachers,id'],
        ]);

        $shiftId = ! empty($v['attendance_shift_id']) ? (int) $v['attendance_shift_id'] : null;
        $updated = Teacher::query()
            ->whereIn('id', $v['teacher_ids'])
            ->update(['attendance_shift_id' => $shiftId]);

        $shiftName = $shiftId ? (AttendanceShift::query()->find($shiftId)?->name ?? "#{$shiftId}") : 'Default School Shift';

        AuditLog::record(
            'attendance_shift.assigned',
            null,
            null,
            ['shift_id' => $shiftId, 'teacher_ids' => $v['teacher_ids']],
            $request->user()?->id,
            $request->ip(),
            "Assigned {$updated} teacher(s) to {$shiftName}"
        );

        return back()->with('status', "Assigned {$updated} teacher(s) to '{$shiftName}'.");
    }

    /**
     * @return array<string, mixed>
     */
    private function validateShift(Request $request): array
    {
        // Accept both early_leave_threshold_minutes and early_leave_minutes from forms
        if (! $request->has('early_leave_threshold_minutes') && $request->has('early_leave_minutes')) {
            $request->merge(['early_leave_threshold_minutes' => $request->input('early_leave_minutes')]);
        }

        $v = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'start_time' => ['required', 'regex:/^\d{2}:\d{2}$/'],
            'end_time' => ['required', 'regex:/^\d{2}:\d{2}$/'],
            'late_after_minutes' => ['nullable', 'integer', 'min:0', 'max:240'],
            'early_leave_threshold_minutes' => ['nullable', 'integer', 'min:0', 'max:240'],
            'absent_cutoff_time' => ['nullable', 'regex:/^\d{2}:\d{2}$/'],
            'min_punches' => ['nullable', 'integer', 'min:1', 'max:10'],
            'half_day_minutes' => ['nullable', 'integer', 'min:0', 'max:720'],
            'calculation_method' => ['nullable', Rule::in([
                AttendanceRuleResolver::METHOD_PUNCH_STATE,
                AttendanceRuleResolver::METHOD_FIRST_IN_LAST_OUT,
            ])],
            'is_overnight' => ['nullable', 'boolean'],
            'is_default' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        return [
            'name' => trim($v['name']),
            'start_time' => $v['start_time'],
            'end_time' => $v['end_time'],
            'late_after_minutes' => $request->filled('late_after_minutes') ? (int) $v['late_after_minutes'] : null,
            'early_leave_threshold_minutes' => $request->filled('early_leave_threshold_minutes') ? (int) $v['early_leave_threshold_minutes'] : null,
            'absent_cutoff_time' => $request->filled('absent_cutoff_time') ? $v['absent_cutoff_time'] : null,
            'min_punches' => $request->filled('min_punches') ? (int) $v['min_punches'] : null,
            'half_day_minutes' => $request->filled('half_day_minutes') ? (int) $v['half_day_minutes'] : null,
            'calculation_method' => $request->filled('calculation_method') ? $v['calculation_method'] : null,
            'is_overnight' => $request->boolean('is_overnight', false),
            'is_default' => $request->boolean('is_default', false),
            'is_active' => $request->boolean('is_active', true),
        ];
    }
}
