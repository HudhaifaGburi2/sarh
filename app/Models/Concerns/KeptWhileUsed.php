<?php

namespace App\Models\Concerns;

/**
 * Refuses to be deleted while other records need it: delete() returns false and the admin says
 * so. Asked before anything else happens, because the media library would already have removed
 * the photos when the database refuses.
 */
trait KeptWhileUsed
{
    abstract public function isUsed(): bool;

    protected static function booting(): void
    {
        static::deleting(fn (self $model): ?bool => $model->isUsed() ? false : null);
    }
}
