<?php

namespace App\Http\Middleware;

use App\Support\Locales;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The driver app and its API: off (404) until SARH_FEATURE_DRIVER_APP is on. The API answers
 * in the language the app sends (Accept-Language: ar or en), and nothing it says is cached.
 */
class DriverApp
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless((bool) config('sarh.features.driver_app'), 404);

        if (! $request->is('api/*')) {
            return $next($request);
        }

        $locale = substr((string) $request->header('Accept-Language'), 0, 2);
        app()->setLocale(Locales::supports($locale) ? $locale : Locales::SOURCE);

        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
