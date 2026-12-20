<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Behind Cloudflare and Coolify's proxy, the address the app sees is a Cloudflare edge
 * server; the visitor's own is in CF-Connecting-IP. Rate limits and logs need the
 * visitor's. The header is believed only from Cloudflare's ranges (config/sarh.php), so a
 * request sent straight to the server cannot pretend to be someone else (ADR 0008).
 */
class UseCloudflareVisitorIp
{
    public function handle(Request $request, Closure $next): Response
    {
        $visitor = $request->headers->get('CF-Connecting-IP');

        if ($visitor !== null
            && filter_var($visitor, FILTER_VALIDATE_IP) !== false
            && IpUtils::checkIp((string) $request->ip(), config('sarh.cloudflare_ips'))) {
            // The proxy in front (trusted) passed this on: Request::ip() now returns it.
            $request->headers->set('X-Forwarded-For', $visitor);

            if (IpUtils::checkIp((string) $request->server('REMOTE_ADDR'), config('sarh.cloudflare_ips'))) {
                // No proxy between Cloudflare and the app (not how Coolify runs it, but safe).
                $request->server->set('REMOTE_ADDR', $visitor);
            }
        }

        return $next($request);
    }
}
