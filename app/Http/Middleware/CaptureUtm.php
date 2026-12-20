<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps the first utm_source, utm_medium and utm_campaign of a visit in the session, so a
 * quotation request made pages later still records the campaign that brought the visitor.
 */
class CaptureUtm
{
    public const SESSION_KEY = 'utm';

    public const KEYS = ['utm_source', 'utm_medium', 'utm_campaign'];

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('GET') && $request->hasSession() && ! $request->session()->has(self::SESSION_KEY)) {
            $utm = array_filter(array_map(
                fn ($value) => is_string($value) ? mb_substr(trim($value), 0, 100) : null,
                $request->only(self::KEYS),
            ));

            if ($utm !== []) {
                $request->session()->put(self::SESSION_KEY, $utm);
            }
        }

        return $next($request);
    }
}
