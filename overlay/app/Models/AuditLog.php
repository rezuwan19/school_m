<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\UploadedFile;

class AuditLog extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    /**
     * Tracks whether at least one explicit domain AuditLog::record() fired during the current HTTP request,
     * allowing AuditMutationMiddleware to avoid duplicate entries while guaranteeing 100% coverage.
     */
    public static bool $recordedInRequest = false;

    /** @var array<int, string> */
    private const REDACTED_KEYS = [
        'password',
        'current_password',
        'new_password',
        'new_password_confirmation',
        'password_confirmation',
        'remember_token',
        '_token',
        'telegram_bot_token',
        'telegram.bot_token',
        'bot_token',
    ];

    protected $casts = [
        'old_values' => 'array',
        'new_values' => 'array',
        'created_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // Append-only tamper protection: audit logs cannot be modified or deleted via Eloquent.
        static::updating(fn () => false);
        static::deleting(fn () => false);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function targetLabel(): string
    {
        if (! $this->auditable_type) {
            return '-';
        }

        $short = class_basename($this->auditable_type);

        return $this->auditable_id ? "{$short} #{$this->auditable_id}" : $short;
    }

    public static function sanitizeValues(?array $values): ?array
    {
        if ($values === null) {
            return null;
        }

        $clean = [];
        foreach ($values as $key => $val) {
            $keyStr = strtolower((string) $key);
            if ($keyStr === '_token' || $keyStr === '_method') {
                continue;
            }

            if (in_array($keyStr, self::REDACTED_KEYS, true) || str_contains($keyStr, 'password') || str_contains($keyStr, 'bot_token')) {
                $clean[$key] = ($val === null || $val === '') ? '' : '[REDACTED]';
                continue;
            }

            if ($val instanceof UploadedFile) {
                $clean[$key] = [
                    'uploaded_file' => $val->getClientOriginalName(),
                    'size_bytes' => $val->getSize(),
                ];
                continue;
            }

            if (is_array($val)) {
                $clean[$key] = self::sanitizeValues($val);
                continue;
            }

            if (is_string($val) && mb_strlen($val) > 1000) {
                $clean[$key] = mb_substr($val, 0, 1000) . '…';
                continue;
            }

            $clean[$key] = $val;
        }

        return $clean;
    }

    public static function record(
        string $event,
        ?Model $auditable = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?int $userId = null,
        ?string $ip = null,
        ?string $description = null,
        bool $markDomainEvent = true
    ): self {
        $authUser = auth()->user();
        $resolvedUserId = $userId ?? $authUser?->id;

        $actor = null;
        if ($resolvedUserId !== null) {
            if ($authUser && (int) $authUser->id === (int) $resolvedUserId) {
                $actor = $authUser;
            } else {
                $actor = User::find($resolvedUserId);
            }
        }

        $roles = null;
        if ($actor && method_exists($actor, 'getRoleNames')) {
            try {
                $roles = $actor->getRoleNames()->implode(', ') ?: null;
            } catch (\Throwable) {
                $roles = null;
            }
        }

        $req = app()->bound('request') ? request() : null;

        if ($markDomainEvent) {
            self::$recordedInRequest = true;
        }

        return self::create([
            'user_id' => $resolvedUserId,
            'actor_name' => $actor ? mb_substr((string) $actor->name, 0, 150) : null,
            'actor_email' => $actor ? mb_substr((string) $actor->email, 0, 150) : null,
            'actor_roles' => $roles ? mb_substr($roles, 0, 150) : null,
            'event' => mb_substr($event, 0, 50),
            'description' => $description !== null ? mb_substr($description, 0, 255) : null,
            'auditable_type' => $auditable ? $auditable->getMorphClass() : null,
            'auditable_id' => $auditable?->getKey(),
            'old_values' => self::sanitizeValues($oldValues),
            'new_values' => self::sanitizeValues($newValues),
            'ip_address' => $ip ?? $req?->ip(),
            'method' => $req ? mb_substr((string) $req->method(), 0, 12) : null,
            'url' => $req ? mb_substr('/' . ltrim((string) $req->path(), '/'), 0, 255) : null,
            'user_agent' => $req && $req->userAgent() ? mb_substr((string) $req->userAgent(), 0, 255) : null,
            'created_at' => now(),
        ]);
    }
}
