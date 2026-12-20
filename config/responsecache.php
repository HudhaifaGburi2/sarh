<?php

use App\Http\Cache\GuestPageProfile;
use Spatie\ResponseCache\Hasher\DefaultHasher;
use Spatie\ResponseCache\Replacers\CsrfTokenReplacer;
use Spatie\ResponseCache\Serializers\JsonSerializer;

/*
 * Full-page cache for the public site (spatie/laravel-responsecache). Guests get stored
 * pages; staff never do. Saving content empties it (App\Models\Concerns\ClearsResponseCache,
 * and AppServiceProvider for settings). The store lives inside the container, so each
 * release starts empty (ADR 0008).
 * Reasons: docs/adr/0007-seo-analytics-accessibility-performance.md.
 */
return [

    // Unset or empty: on in production only (env() returns '' for an empty value, not the default).
    'enabled' => in_array(env('RESPONSE_CACHE_ENABLED'), [null, ''], true)
        ? env('APP_ENV') === 'production'
        : (bool) env('RESPONSE_CACHE_ENABLED'),

    'cache' => [
        // config/cache.php: a file store of its own, so clearing it touches nothing else.
        'store' => env('RESPONSE_CACHE_DRIVER', 'responses'),
        // Edits clear it at once; the lifetime only bounds pages that hold the date.
        'lifetime_in_seconds' => (int) env('RESPONSE_CACHE_LIFETIME', 60 * 60 * 24),
        'tag' => '',
    ],

    'minimum_requests' => [
        'count' => 1,
        'lifetime_in_seconds' => 60 * 60 * 24,
        'store' => null,
    ],

    'bypass' => [
        'header_name' => env('CACHE_BYPASS_HEADER_NAME'),
        'header_value' => env('CACHE_BYPASS_HEADER_VALUE'),
    ],

    'debug' => [
        'enabled' => env('APP_DEBUG', false),
        'cache_time_header_name' => 'X-Cache-Time',
        'cache_status_header_name' => 'X-Cache-Status',
        'cache_age_header_name' => 'X-Cache-Age',
        'cache_key_header_name' => 'X-Cache-Key',
    ],

    // Campaign tags do not make a different page (CaptureUtm still keeps them: it runs first).
    'ignored_query_parameters' => [
        'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'gclid', 'fbclid',
    ],

    'excluded_request_headers' => [
        'X-Livewire',
        'X-Livewire-Navigate',
    ],

    'cache_profile' => GuestPageProfile::class,

    'hasher' => DefaultHasher::class,

    'serializer' => JsonSerializer::class,

    // The stored page carries a placeholder; each visitor gets their own CSRF token back.
    'replacers' => [
        CsrfTokenReplacer::class,
    ],
];
