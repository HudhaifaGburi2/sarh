<?php

namespace App\Models\Concerns;

use Spatie\ResponseCache\Facades\ResponseCache;

/**
 * Content shown on public pages: saving or deleting it empties the full-page cache, so
 * visitors see the change on their next page.
 */
trait ClearsResponseCache
{
    public static function bootClearsResponseCache(): void
    {
        $clear = function (self $model): void {
            if ($model->isOnPublicPages()) {
                ResponseCache::clear();
            }
        };

        static::saved($clear);
        static::deleted($clear);
    }

    protected function isOnPublicPages(): bool
    {
        return true;
    }
}
