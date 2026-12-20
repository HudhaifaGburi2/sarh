<?php

namespace App\Http\Middleware;

use App\Support\Locales;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Admin interface language, chosen from the user menu and kept in the session.
 * Arabic by default (APP_LOCALE). Content languages are switched separately on each form.
 */
class SetAdminLocale
{
    public const SESSION_KEY = 'admin_locale';

    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->hasSession() ? $request->session()->get(self::SESSION_KEY) : null;

        if (is_string($locale) && Locales::supports($locale)) {
            app()->setLocale($locale);
        }

        return $next($request);
    }
}
