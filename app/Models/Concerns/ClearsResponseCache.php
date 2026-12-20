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
        static::saved(fn () => ResponseCache::clear());
        static::deleted(fn () => ResponseCache::clear());
    }
}
