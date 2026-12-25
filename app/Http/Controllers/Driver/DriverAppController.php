<?php

namespace App\Http\Controllers\Driver;

use App\Http\Controllers\Controller;
use App\PhoneLogin\PhoneLogin;
use App\Support\BrandTokens;
use App\Support\Locales;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Vite;

/**
 * The driver app: one page per language (/driver in Arabic, /driver/en), the web app
 * manifest and the service worker. The page holds no personal data, so the phone may keep
 * a copy and open it without internet; everything about the driver comes from /api/v1.
 */
class DriverAppController extends Controller
{
    private const FONTS = [
        'ar' => ['ibm-plex-sans-arabic-arabic-400-normal', 'ibm-plex-sans-arabic-arabic-600-normal', 'ibm-plex-sans-arabic-latin-400-normal', 'noto-kufi-arabic-arabic-800-normal'],
        'en' => ['ibm-plex-sans-arabic-latin-400-normal', 'ibm-plex-sans-arabic-latin-600-normal'],
    ];

    public function show(PhoneLogin $login, string $locale = Locales::SOURCE): Response
    {
        app()->setLocale($locale);

        return response()
            ->view('driver.app', ['locale' => $locale, 'dir' => Locales::dir($locale), 'open' => $login->isOpen(), 'chat' => $login->chatLink(), 'preload' => array_slice(self::FONTS[$locale], 0, 2)])
            ->header('Cache-Control', 'no-cache, private')
            ->header('X-Robots-Tag', 'noindex');
    }

    public function manifest(string $locale): JsonResponse
    {
        $start = self::path($locale);

        return response()->json([
            'id' => '/driver',
            'name' => __('driver.app_name', [], $locale),
            'short_name' => __('driver.app_short_name', [], $locale),
            'lang' => $locale,
            'dir' => Locales::dir($locale),
            'start_url' => $start,
            'scope' => '/driver',
            'display' => 'standalone',
            'orientation' => 'portrait',
            'background_color' => BrandTokens::get('sand-50'),
            'theme_color' => BrandTokens::get('navy-900'),
            'icons' => [
                ['src' => '/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png'],
                ['src' => '/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png'],
                ['src' => '/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
        ], headers: ['Content-Type' => 'application/manifest+json', 'Cache-Control' => 'public, max-age=3600'], options: JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function serviceWorker(): Response
    {
        $files = [
            self::path('ar'), self::path('en'),
            ...array_map(self::relative(...), [
                Vite::asset('resources/css/app.css'),
                Vite::asset('resources/js/driver.js'),
                Vite::asset('resources/images/logos/horizontal-ar-reverse.svg'),
                Vite::asset('resources/images/logos/horizontal-en-reverse.svg'),
                ...array_map(fn (string $font): string => Vite::asset("resources/fonts/{$font}.woff2"), array_unique(array_merge(...array_values(self::FONTS)))),
            ]),
        ];

        // What the phone says by itself when the internet is back and the app is closed.
        $waiting = collect(Locales::codes())->mapWithKeys(fn (string $locale): array => [$locale => [
            'title' => __('news.push.waiting.title', [], $locale), 'body' => __('news.push.waiting.text', [], $locale),
            'icon' => '/icon-192.png', 'tag' => 'outbox', 'lang' => $locale, 'dir' => Locales::dir($locale), 'data' => ['path' => self::path($locale).'#trip'],
        ]])->all();

        // The page's own text is part of the version, so a new wording reaches phones too.
        $version = substr(sha1(implode('|', $files).collect(File::allFiles(resource_path('views/driver')))->max->getMTime().config('sentry.release')), 0, 12);

        return response(view('driver.service-worker', ['version' => $version, 'files' => $files, 'waiting' => $waiting])->render(), 200, [
            'Content-Type' => 'text/javascript; charset=utf-8',
            'Service-Worker-Allowed' => '/driver',
            'Cache-Control' => 'no-cache',
        ]);
    }

    private static function path(string $locale): string
    {
        return $locale === Locales::SOURCE ? '/driver' : "/driver/{$locale}";
    }

    private static function relative(string $url): string
    {
        return (string) parse_url($url, PHP_URL_PATH);
    }
}
