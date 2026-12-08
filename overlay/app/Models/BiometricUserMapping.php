<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

class BiometricUserMapping extends Model
{
    public const GLOBAL_SCOPE = 'global';

    protected $guarded = [];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $mapping): void {
            $mapping->device_user_id = trim((string) $mapping->device_user_id);
            $mapping->scope_key = self::computeScopeKey(
                $mapping->biometric_device_id !== null ? (int) $mapping->biometric_device_id : null
            );
        });
    }

    public static function computeScopeKey(?int $deviceId): string
    {
        return $deviceId !== null && $deviceId > 0
            ? 'device:' . $deviceId
            : self::GLOBAL_SCOPE;
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(BiometricDevice::class, 'biometric_device_id');
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }

    /**
     * Resolve active teacher mapping with strict priority:
     * 1) Device-specific mapping (`scope_key = device:{id}`)
     * 2) Global fallback mapping (`scope_key = global`) only when no device-specific mapping exists.
     */
    public static function resolveForDevice(int $deviceId, string $deviceUserId): ?self
    {
        $cleanUserId = trim($deviceUserId);
        if ($cleanUserId === '') {
            return null;
        }

        $deviceSpecific = self::query()
            ->where('scope_key', self::computeScopeKey($deviceId))
            ->where('device_user_id', $cleanUserId)
            ->where('is_active', true)
            ->first();

        if ($deviceSpecific) {
            return $deviceSpecific;
        }

        return self::query()
            ->where('scope_key', self::GLOBAL_SCOPE)
            ->where('device_user_id', $cleanUserId)
            ->where('is_active', true)
            ->first();
    }

    /**
     * Report cross-scope overrides/conflicts where the same device_user_id maps to different
     * teachers across global and device-specific scopes.
     *
     * @return Collection<int, array{device_user_id: string, global_teacher_id: int, device_id: int, device_teacher_id: int}>
     */
    public static function findCrossScopeConflicts(): Collection
    {
        $active = self::query()->where('is_active', true)->get();
        $globals = $active->where('scope_key', self::GLOBAL_SCOPE)->keyBy('device_user_id');

        $conflicts = collect();
        foreach ($active->where('scope_key', '!=', self::GLOBAL_SCOPE) as $deviceMap) {
            $globalMap = $globals->get($deviceMap->device_user_id);
            if ($globalMap && (int) $globalMap->teacher_id !== (int) $deviceMap->teacher_id) {
                $conflicts->push([
                    'device_user_id' => $deviceMap->device_user_id,
                    'global_teacher_id' => (int) $globalMap->teacher_id,
                    'device_id' => (int) $deviceMap->biometric_device_id,
                    'device_teacher_id' => (int) $deviceMap->teacher_id,
                ]);
            }
        }

        return $conflicts;
    }
}
