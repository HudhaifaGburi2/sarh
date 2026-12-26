<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Security headers on every page, the admin included (ADR 0008). The content security
 * policy allows our own origin, Cloudflare Turnstile when it is on, and the analytics
 * host when one is set. Scripts keep 'unsafe-inline' and 'unsafe-eval': Livewire and
 * Alpine (Filament too) need them, and a nonce would switch 'unsafe-inline' off. What it
 * still blocks: scripts, frames, forms and connections to any other site, plugins, and
 * the site being framed elsewhere. SARH_CSP=report sends it as report-only, off removes it.
 */
class SecurityHeaders
{
    private const TURNSTILE = 'https://challenges.cloudflare.com';

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $headers = $response->headers;
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('X-Frame-Options', 'SAMEORIGIN');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        // Only the driver app may ask where the phone is (ADR 0014), and the registration of a factory (ADR 0030).
        $place = $request->is('driver', 'driver/*', '*/account/register') ? '(self)' : '()';
        $headers->set('Permissions-Policy', "camera=(), microphone=(), geolocation={$place}, payment=(), usb=(), browsing-topics=()");

        if ($request->isSecure() && app()->isProduction()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        $mode = config('sarh.csp');

        // The Vite dev server serves scripts from another port: no policy while it runs.
        if ($mode !== 'off' && ! Vite::isRunningHot()) {
            $name = $mode === 'report' ? 'Content-Security-Policy-Report-Only' : 'Content-Security-Policy';
            $headers->set($name, self::policy($request->isSecure(), $request->is('admin/truck-map') ? config('sarh.map_tiles') : null));
        }

        return $response;
    }

    /** @param string|null $tiles the map pictures' address, on the page that shows them */
    public static function policy(bool $secure = true, ?string $tiles = null): string
    {
        $analytics = self::origin(config('sarh.analytics.script'));
        // Photos and films use the media disk's address (APP_URL): the same origin unless
        // the site is reached under another name.
        $media = self::origin(config('filesystems.disks.media.url'));
        $turnstile = filled(config('sarh.turnstile.site_key')) ? self::TURNSTILE : null;

        $sources = fn (?string ...$extra): string => implode(' ', array_filter(["'self'", ...$extra]));

        $directives = [
            'default-src' => "'self'",
            'script-src' => $sources("'unsafe-inline'", "'unsafe-eval'", $analytics, $turnstile),
            'style-src' => "'self' 'unsafe-inline'",
            'img-src' => $sources($media, self::origin($tiles), 'data:', 'blob:'),
            'font-src' => "'self' data:",
            'connect-src' => $sources($analytics, $turnstile),
            'media-src' => $sources($media, 'blob:'),
            'frame-src' => $turnstile ?? "'none'",
            'worker-src' => "'self' blob:",
            'object-src' => "'none'",
            'base-uri' => "'self'",
            'form-action' => "'self'",
            'frame-ancestors' => "'self'",
        ];

        $policy = collect($directives)->map(fn (string $value, string $name): string => "{$name} {$value}")->implode('; ');

        return $secure ? $policy.'; upgrade-insecure-requests' : $policy;
    }

    /** "https://stats.example.com/script.js" → "https://stats.example.com" */
    private static function origin(?string $url): ?string
    {
        $parts = parse_url((string) $url);

        if (! isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        return $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
    }
}
