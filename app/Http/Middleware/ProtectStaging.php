<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * The staging site asks for a password (user "sarh", SARH_STAGING_PASSWORD) on every page
 * except /up, which Coolify's health check calls, and what Meta calls or fetches, which is signed.
 * Off while the password is empty. The browser is remembered with a cookie: it does not give the
 * password when it fetches the driver app's service worker, and an installed app asks each time.
 */
class ProtectStaging
{
    public const USER = 'sarh';

    public const COOKIE = 'sarh_staging';

    private const DAYS = 30;

    public function handle(Request $request, Closure $next): Response
    {
        $password = (string) config('sarh.staging_password');

        if ($password === '' || $request->is('up', 'webhooks/whatsapp', 'whatsapp/receipts/*')) {
            return $next($request);
        }

        // Another password, or another APP_KEY, forgets every browser.
        $pass = hash_hmac('sha256', 'staging:'.$password, (string) config('app.key'));

        if (hash_equals($pass, (string) $request->cookies->get(self::COOKIE))) {
            return $next($request);
        }

        if (hash_equals(self::USER, (string) $request->getUser())
            && hash_equals($password, (string) $request->getPassword())) {
            $response = $next($request);
            $response->headers->setCookie(Cookie::create(self::COOKIE, $pass, now()->addDays(self::DAYS), secure: $request->isSecure()));

            return $response;
        }

        return response('Staging: sign in to continue.', 401, [
            'WWW-Authenticate' => 'Basic realm="Sarh Al-Ofuq staging", charset="UTF-8"',
            'X-Robots-Tag' => 'noindex, nofollow',
            'Cache-Control' => 'no-store',
        ]);
    }
}
