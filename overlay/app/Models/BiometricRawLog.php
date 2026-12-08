<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BiometricRawLog extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'punched_at' => 'datetime',
        'received_at' => 'datetime',
        'processed_at' => 'datetime',
        'created_at' => 'datetime',
    ];

    public static function computePayloadHash(string $serialNumber, string $rawLine): string
    {
        return hash('sha256', strtoupper(trim($serialNumber)) . '|' . trim($rawLine));
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(BiometricDevice::class, 'biometric_device_id');
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }

    public function mapping(): BelongsTo
    {
        return $this->belongsTo(BiometricUserMapping::class, 'biometric_user_mapping_id');
    }

    public function attendance(): BelongsTo
    {
        return $this->belongsTo(Attendance::class);
    }
}
