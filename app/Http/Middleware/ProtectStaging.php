<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The staging site asks for a password (user "sarh", SARH_STAGING_PASSWORD) on every page
 * except /up, which Coolify's health check calls, and what Meta calls: its signed deliveries, and the
 * signed address of a receipt's photo. Off while the password is empty.
 */
class ProtectStaging
{
    public const USER = 'sarh';

    public function handle(Request $request, Closure $next): Response
    {
        $password = (string) config('sarh.staging_password');

        if ($password === '' || $request->is('up', 'webhooks/whatsapp', 'whatsapp/receipts/*')) {
            return $next($request);
        }

        if (hash_equals(self::USER, (string) $request->getUser())
            && hash_equals($password, (string) $request->getPassword())) {
            return $next($request);
        }

        return response('Staging: sign in to continue.', 401, [
            'WWW-Authenticate' => 'Basic realm="Sarh Al-Ofuq staging", charset="UTF-8"',
            'X-Robots-Tag' => 'noindex, nofollow',
            'Cache-Control' => 'no-store',
        ]);
    }
}
