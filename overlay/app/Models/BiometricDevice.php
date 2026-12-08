<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BiometricDevice extends Model
{
    protected $guarded = [];

    protected $hidden = ['push_token'];

    protected $casts = [
        'is_enabled' => 'boolean',
        'last_seen_at' => 'datetime',
        'last_sync_at' => 'datetime',
        'meta' => 'array',
    ];

    public function deviceLogs(): HasMany
    {
        return $this->hasMany(BiometricDeviceLog::class, 'biometric_device_id');
    }

    public function rawLogs(): HasMany
    {
        return $this->hasMany(BiometricRawLog::class, 'biometric_device_id');
    }

    public function userMappings(): HasMany
    {
        return $this->hasMany(BiometricUserMapping::class, 'biometric_device_id');
    }

    /**
     * Derive real-time connection status strictly from last_seen_at vs configured offline threshold.
     */
    public function connectionStatus(?int $offlineMinutes = null): string
    {
        if (! $this->last_seen_at) {
            return 'unknown';
        }

        if ($offlineMinutes === null) {
            try {
                $offlineMinutes = (int) Setting::get('attendance.device_offline_minutes', '10');
            } catch (\Throwable) {
                $offlineMinutes = 10;
            }
        }

        $threshold = max(1, $offlineMinutes);

        return $this->last_seen_at->greaterThanOrEqualTo(now()->subMinutes($threshold))
            ? 'online'
            : 'offline';
    }

    /**
     * Verify optional per-device push token using constant-time comparison.
     */
    public function matchesToken(?string $providedToken): bool
    {
        $configured = is_string($this->push_token) ? trim($this->push_token) : '';
        if ($configured === '') {
            return true;
        }

        if (! is_string($providedToken) || trim($providedToken) === '') {
            return false;
        }

        return hash_equals($configured, trim($providedToken));
    }
}
