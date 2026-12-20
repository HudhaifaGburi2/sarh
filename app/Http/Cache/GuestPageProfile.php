<?php

namespace App\Http\Cache;

use Illuminate\Http\Request;
use Spatie\ResponseCache\CacheProfiles\CacheAllSuccessfulGetRequests;
use Symfony\Component\HttpFoundation\Response;

/**
 * Which pages the full-page cache keeps: GET pages for guests, answered 200. Staff see
 * drafts and previews, and a page shown after a redirect may carry a one-time message
 * (a flashed toast or form errors), so neither is stored or served from the cache.
 */
class GuestPageProfile extends CacheAllSuccessfulGetRequests
{
    public function enabled(Request $request): bool
    {
        if (! parent::enabled($request) || $request->user() !== null) {
            return false;
        }

        return ! $request->hasSession() || $request->session()->get('_flash.old', []) === [];
    }

    public function shouldCacheResponse(Response $response): bool
    {
        return $response->getStatusCode() === 200 && $this->hasCacheableContentType($response);
    }

    public function useCacheNameSuffix(Request $request): string
    {
        return '';
    }
}
