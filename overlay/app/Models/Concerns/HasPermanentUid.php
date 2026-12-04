<?php

namespace App\Models\Concerns;

use App\Services\Identity\UidSequence;
use LogicException;

/**
 * স্থায়ী ইউনিক আইডি: তৈরির সময় একবার বসে, কখনো বদলায় না, রেকর্ড স্থায়ীভাবে মোছা যায় না।
 * মডেলে `public const UID_PREFIX = 'S';` থাকতে হবে।
 */
trait HasPermanentUid
{
    public static function bootHasPermanentUid(): void
    {
        static::creating(function ($model) {
            if (empty($model->uid)) {
                $model->uid = UidSequence::nextUid($model::UID_PREFIX);
            }
        });

        static::updating(function ($model) {
            if ($model->isDirty('uid') && $model->getOriginal('uid') !== null) {
                throw new LogicException('A permanent UID can never be changed.');
            }
        });

        static::forceDeleting(function () {
            throw new LogicException('Records with a permanent UID cannot be permanently deleted. Mark them as left instead.');
        });
    }
}
