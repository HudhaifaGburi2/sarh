<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Only Meta, with the app's secret, may deliver messages. Off (404) until SARH_FEATURE_WHATSAPP_BOT is on. */
class WhatsAppWebhook
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless((bool) config('sarh.features.whatsapp_bot'), 404);

        if ($request->isMethod('POST')) {
            $secret = (string) config('sarh.whatsapp.app_secret');
            $signature = (string) $request->header('X-Hub-Signature-256');

            abort_if($secret === '' || ! hash_equals('sha256='.hash_hmac('sha256', $request->getContent(), $secret), $signature), 403);
        }

        return $next($request);
    }
}
