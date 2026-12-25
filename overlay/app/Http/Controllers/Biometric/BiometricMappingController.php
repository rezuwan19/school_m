<?php

namespace App\Http\Controllers\Biometric;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\BiometricDevice;
use App\Models\BiometricRawLog;
use App\Models\BiometricUserMapping;
use App\Models\Teacher;
use App\Services\Biometric\BiometricAttendanceProcessor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class BiometricMappingController extends Controller
{
    public function index(): View
    {
        $mappings = BiometricUserMapping::query()
            ->with(['device', 'teacher.user'])
            ->orderBy('scope_key')
            ->orderBy('device_user_id')
            ->get();

        $mappedTeacherIds = $mappings
            ->where('is_active', true)
            ->pluck('teacher_id')
            ->filter()
            ->unique()
            ->values()
            ->all();

        $devices = BiometricDevice::query()->orderBy('name')->get();
        $teachers = Teacher::query()
            ->attendanceTracked()
            ->with('user')
            ->where('is_active', true)
            ->where('status', 'active')
            ->when($mappedTeacherIds !== [], fn ($q) => $q->whereNotIn('id', $mappedTeacherIds))
            ->orderBy('employee_no')
            ->get();

        $unmappedPins = BiometricRawLog::query()
            ->select([
                'biometric_device_id',
                'serial_number',
                'device_user_id',
                DB::raw('COUNT(*) as punch_count'),
                DB::raw('MIN(punched_at) as first_seen'),
                DB::raw('MAX(punched_at) as last_seen'),
            ])
            ->whereNull('teacher_id')
            ->where('processing_status', 'unmapped_user')
            ->groupBy('biometric_device_id', 'serial_number', 'device_user_id')
            ->orderByDesc('last_seen')
            ->get();

        $conflicts = BiometricUserMapping::findCrossScopeConflicts();

        return view('biometric.mappings', [
            'mappings' => $mappings,
            'devices' => $devices,
            'teachers' => $teachers,
            'unmappedPins' => $unmappedPins,
            'conflicts' => $conflicts,
        ]);
    }

    public function store(Request $request, BiometricAttendanceProcessor $processor): RedirectResponse
    {
        $v = $request->validate([
            'biometric_device_id' => ['nullable', 'integer', 'exists:biometric_devices,id'],
            'device_user_id' => ['required', 'string', 'max:64'],
            'teacher_id' => ['required', 'integer', 'exists:teachers,id'],
            'reprocess_retroactive' => ['nullable', 'boolean'],
        ]);

        $deviceId = ! empty($v['biometric_device_id']) ? (int) $v['biometric_device_id'] : null;
        $scopeKey = BiometricUserMapping::computeScopeKey($deviceId);
        $cleanPin = trim($v['device_user_id']);
        $teacherId = (int) $v['teacher_id'];

        $pinTaken = BiometricUserMapping::query()
            ->where('scope_key', $scopeKey)
            ->where('device_user_id', $cleanPin)
            ->exists();
        if ($pinTaken) {
            return back()->withErrors([
                'device_user_id' => "Device PIN '{$cleanPin}' is already mapped in scope '{$scopeKey}'.",
            ])->withInput();
        }

        $teacherTaken = BiometricUserMapping::query()
            ->where('scope_key', $scopeKey)
            ->where('teacher_id', $teacherId)
            ->exists();
        if ($teacherTaken) {
            return back()->withErrors([
                'teacher_id' => "Selected teacher already has a biometric PIN mapping in scope '{$scopeKey}'.",
            ])->withInput();
        }

        $mapping = BiometricUserMapping::query()->create([
            'biometric_device_id' => $deviceId,
            'device_user_id' => $cleanPin,
            'teacher_id' => $teacherId,
            'is_active' => true,
        ]);

        $recalculatedDays = 0;
        if ($request->boolean('reprocess_retroactive', true)) {
            $recalculatedDays = $processor->linkAndRecalculateForMapping($mapping);
        }

        AuditLog::record(
            'biometric_mapping.created',
            $mapping,
            null,
            [
                'scope_key' => $mapping->scope_key,
                'device_user_id' => $mapping->device_user_id,
                'teacher_id' => $mapping->teacher_id,
                'recalculated_days' => $recalculatedDays,
            ],
            $request->user()?->id,
            $request->ip(),
            "Mapped biometric PIN {$mapping->device_user_id} ({$mapping->scope_key}) to teacher #{$mapping->teacher_id}"
        );

        $msg = "Mapped PIN '{$mapping->device_user_id}' ({$mapping->scope_key}).";
        if ($recalculatedDays > 0) {
            $msg .= " Retroactively processed {$recalculatedDays} attendance day(s).";
        }

        return back()->with('status', $msg);
    }

    public function destroy(Request $request, BiometricUserMapping $mapping): RedirectResponse
    {
        $before = [
            'scope_key' => $mapping->scope_key,
            'device_user_id' => $mapping->device_user_id,
            'teacher_id' => $mapping->teacher_id,
        ];

        $mapping->delete();

        AuditLog::record(
            'biometric_mapping.deleted',
            null,
            $before,
            null,
            $request->user()?->id,
            $request->ip(),
            "Removed biometric PIN mapping {$before['device_user_id']} ({$before['scope_key']})"
        );

        return back()->with('status', "Biometric mapping for PIN '{$before['device_user_id']}' removed.");
    }
}
