<?php

namespace App\Http\Controllers\Biometric;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\BiometricDevice;
use App\Models\BiometricDeviceLog;
use App\Models\Setting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class BiometricDeviceController extends Controller
{
    public function index(Request $request): View
    {
        $offlineMinutes = max(1, (int) Setting::get('attendance.device_offline_minutes', '10'));

        $devices = BiometricDevice::query()
            ->withCount(['rawLogs', 'userMappings'])
            ->orderBy('name')
            ->get();

        $logQuery = BiometricDeviceLog::query()->with('device')->orderByDesc('id');

        if ($request->filled('device_id')) {
            $logQuery->where('biometric_device_id', (int) $request->query('device_id'));
        }
        if ($request->filled('http_status')) {
            $logQuery->where('http_status', (int) $request->query('http_status'));
        }
        if ($request->filled('date')) {
            $logQuery->whereDate('created_at', (string) $request->query('date'));
        }

        $logs = $logQuery->limit(50)->get();

        $appUrl = rtrim((string) config('app.url', $request->getSchemeAndHttpHost()), '/');
        $parsedHost = parse_url($appUrl, PHP_URL_HOST) ?: $request->getHost();
        $parsedScheme = parse_url($appUrl, PHP_URL_SCHEME) ?: $request->getScheme();
        $parsedPort = parse_url($appUrl, PHP_URL_PORT) ?: ($parsedScheme === 'https' ? 443 : 80);

        return view('biometric.devices', [
            'devices' => $devices,
            'logs' => $logs,
            'offlineMinutes' => $offlineMinutes,
            'filters' => $request->only(['device_id', 'http_status', 'date']),
            'admsHost' => $parsedHost,
            'admsPort' => $parsedPort,
            'admsEndpoint' => $appUrl . '/iclock/cdata',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge([
            'serial_number' => strtoupper(trim((string) $request->input('serial_number', ''))),
        ]);

        $v = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'serial_number' => ['required', 'string', 'max:64', 'unique:biometric_devices,serial_number'],
            'model' => ['nullable', 'string', 'max:80'],
            'location' => ['nullable', 'string', 'max:120'],
            'push_token' => ['nullable', 'string', 'max:120'],
            'is_enabled' => ['nullable', 'boolean'],
        ]);

        $device = BiometricDevice::query()->create([
            'name' => trim($v['name']),
            'serial_number' => $v['serial_number'],
            'model' => trim((string) ($v['model'] ?? '')) ?: 'ZKTeco SenseFace 2A',
            'location' => trim((string) ($v['location'] ?? '')) ?: null,
            'protocol_mode' => 'ta_push',
            'push_token' => trim((string) ($v['push_token'] ?? '')) ?: null,
            'is_enabled' => $request->boolean('is_enabled', true),
        ]);

        AuditLog::record(
            'biometric_device.created',
            $device,
            null,
            ['name' => $device->name, 'serial_number' => $device->serial_number, 'is_enabled' => $device->is_enabled],
            $request->user()?->id,
            $request->ip(),
            "Registered biometric device {$device->name} ({$device->serial_number})"
        );

        return back()->with('status', "Biometric device '{$device->name}' ({$device->serial_number}) registered.");
    }

    public function update(Request $request, BiometricDevice $device): RedirectResponse
    {
        $request->merge([
            'serial_number' => strtoupper(trim((string) $request->input('serial_number', $device->serial_number))),
        ]);

        $v = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'serial_number' => ['required', 'string', 'max:64', Rule::unique('biometric_devices', 'serial_number')->ignore($device->id)],
            'model' => ['nullable', 'string', 'max:80'],
            'location' => ['nullable', 'string', 'max:120'],
            'is_enabled' => ['nullable', 'boolean'],
        ]);

        $before = [
            'name' => $device->name,
            'serial_number' => $device->serial_number,
            'location' => $device->location,
            'is_enabled' => $device->is_enabled,
        ];

        $device->update([
            'name' => trim($v['name']),
            'serial_number' => $v['serial_number'],
            'model' => trim((string) ($v['model'] ?? '')) ?: 'ZKTeco SenseFace 2A',
            'location' => trim((string) ($v['location'] ?? '')) ?: null,
            'is_enabled' => $request->boolean('is_enabled', $device->is_enabled),
        ]);

        AuditLog::record(
            'biometric_device.updated',
            $device,
            $before,
            ['name' => $device->name, 'serial_number' => $device->serial_number, 'location' => $device->location, 'is_enabled' => $device->is_enabled],
            $request->user()?->id,
            $request->ip(),
            "Updated biometric device {$device->name} ({$device->serial_number})"
        );

        return back()->with('status', "Device '{$device->name}' updated.");
    }

    public function toggle(Request $request, BiometricDevice $device): RedirectResponse
    {
        $device->update(['is_enabled' => ! $device->is_enabled]);

        AuditLog::record(
            'biometric_device.toggled',
            $device,
            ['is_enabled' => ! $device->is_enabled],
            ['is_enabled' => $device->is_enabled],
            $request->user()?->id,
            $request->ip(),
            ($device->is_enabled ? 'Enabled' : 'Disabled') . " biometric device {$device->serial_number}"
        );

        return back()->with('status', "Device '{$device->name}' is now " . ($device->is_enabled ? 'enabled' : 'disabled') . '.');
    }

    public function rotateToken(Request $request, BiometricDevice $device): RedirectResponse
    {
        if ($request->boolean('clear')) {
            $device->update(['push_token' => null]);

            return back()->with('status', "Push token cleared for '{$device->name}'. Device authenticates by serial number only.");
        }

        $newToken = Str::random(32);
        $device->update(['push_token' => $newToken]);

        return back()
            ->with('status', "New push token generated for '{$device->name}'. Copy it now — it will not be displayed again.")
            ->with('rotated_token_device_id', $device->id)
            ->with('rotated_token_value', $newToken);
    }
}
