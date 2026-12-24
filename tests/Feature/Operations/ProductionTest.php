<?php

use App\Http\Middleware\ProtectStaging;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
| How the app behaves behind Coolify's proxy and Cloudflare (ADR 0008).
*/

beforeEach(function () {
    Route::get('/_test/ip', fn (Request $request) => $request->ip().' '.$request->getScheme());
});

it('takes the visitor address from Cloudflare, and only from Cloudflare', function (array $server, array $headers, string $expected) {
    $this->withServerVariables($server)->withHeaders($headers)->get('/_test/ip')->assertSeeText($expected);
})->with([
    // Cloudflare → Traefik (Docker network) → app: Traefik put the edge server in X-Forwarded-For.
    'through Cloudflare and the proxy' => [['REMOTE_ADDR' => '172.18.0.4'], ['X-Forwarded-For' => '104.16.3.9', 'X-Forwarded-Proto' => 'https', 'CF-Connecting-IP' => '203.0.113.7'], '203.0.113.7 https'],
    'straight from Cloudflare' => [['REMOTE_ADDR' => '2606:4700::1'], ['CF-Connecting-IP' => '2001:db8::7'], '2001:db8::7 http'],
    // Sent straight to the server, past Cloudflare: the header is a lie.
    'a forged header through the proxy' => [['REMOTE_ADDR' => '172.18.0.4'], ['X-Forwarded-For' => '198.51.100.9', 'CF-Connecting-IP' => '203.0.113.7'], '198.51.100.9 http'],
    'a forged header, no proxy' => [['REMOTE_ADDR' => '198.51.100.9'], ['CF-Connecting-IP' => '203.0.113.7'], '198.51.100.9 http'],
    'not an address' => [['REMOTE_ADDR' => '104.16.3.9'], ['CF-Connecting-IP' => 'evil'], '104.16.3.9 http'],
    // A proxy outside the private ranges is not trusted with X-Forwarded-*.
    'an untrusted proxy' => [['REMOTE_ADDR' => '198.51.100.9'], ['X-Forwarded-For' => '203.0.113.7', 'X-Forwarded-Proto' => 'https'], '198.51.100.9 http'],
]);

it('asks for the staging password everywhere but the health check', function () {
    $this->refreshApplicationWithLocale('ar');
    config(['sarh.staging_password' => 'horizon-2026']);

    $this->get('/ar')
        ->assertUnauthorized()
        ->assertHeader('WWW-Authenticate', 'Basic realm="Sarh Al-Ofuq staging", charset="UTF-8"')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN');
    $this->withBasicAuth(ProtectStaging::USER, 'wrong')->get('/ar')->assertUnauthorized();
    $this->withBasicAuth(ProtectStaging::USER, 'horizon-2026')->get('/ar')->assertOk();

    $this->flushHeaders();
    $this->get('/up')->assertOk();
});

it('remembers a browser that gave the staging password: the service worker is fetched without it', function () {
    $this->refreshApplicationWithLocale('ar');
    config(['sarh.staging_password' => 'horizon-2026', 'sarh.features.driver_app' => true]);
    $this->get('/driver/sw.js')->assertUnauthorized()->assertCookieMissing(ProtectStaging::COOKIE);

    $cookie = (string) $this->withBasicAuth(ProtectStaging::USER, 'horizon-2026')->get('/driver')->assertOk()
        ->assertCookieNotExpired(ProtectStaging::COOKIE)->getCookie(ProtectStaging::COOKIE, decrypt: false)?->getValue();

    $this->flushHeaders();
    $this->withUnencryptedCookie(ProtectStaging::COOKIE, $cookie)->get('/driver/sw.js')->assertOk();
    $this->withUnencryptedCookie(ProtectStaging::COOKIE, 'made-up')->get('/driver/sw.js')->assertUnauthorized();

    config(['sarh.staging_password' => 'another-2027']);
    $this->withUnencryptedCookie(ProtectStaging::COOKIE, $cookie)->get('/driver/sw.js')->assertUnauthorized();
});

it('is open when no staging password is set', function () {
    $this->refreshApplicationWithLocale('ar');

    $this->get('/ar')->assertOk();
});

it('sends the security headers and a content security policy', function () {
    $this->refreshApplicationWithLocale('en');

    $response = $this->get('/en')
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeaderMissing('Strict-Transport-Security');

    $policy = $response->headers->get('Content-Security-Policy');
    expect($policy)
        ->toContain("default-src 'self'")
        ->toContain("object-src 'none'")
        ->toContain("frame-ancestors 'self'")
        ->toContain("form-action 'self'")
        ->toContain("frame-src 'none'")
        ->not->toContain('challenges.cloudflare.com')
        ->not->toContain('upgrade-insecure-requests');
});

it('allows the analytics host and Turnstile once they are set', function () {
    config([
        'sarh.analytics.script' => 'https://stats.example.org/script.js',
        'sarh.turnstile.site_key' => '0x4AAAA',
    ]);

    expect(SecurityHeaders::policy())
        ->toContain("script-src 'self' 'unsafe-inline' 'unsafe-eval' https://stats.example.org https://challenges.cloudflare.com;")
        ->toContain("connect-src 'self' https://stats.example.org https://challenges.cloudflare.com;")
        ->toContain('frame-src https://challenges.cloudflare.com;')
        ->toContain('upgrade-insecure-requests');
});

it('can report the policy without enforcing it, or leave it out', function () {
    $this->refreshApplicationWithLocale('en');

    config(['sarh.csp' => 'report']);
    $this->get('/en')->assertHeaderMissing('Content-Security-Policy')->assertHeader('Content-Security-Policy-Report-Only');

    config(['sarh.csp' => 'off']);
    $this->get('/en')->assertHeaderMissing('Content-Security-Policy')->assertHeaderMissing('Content-Security-Policy-Report-Only');
});

it('asks browsers to keep to HTTPS in production', function () {
    $this->refreshApplicationWithLocale('en');
    app()->detectEnvironment(fn () => 'production');

    $this->get('https://localhost/en')->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
});

it('fails the health check when the database cannot be reached', function () {
    $this->get('/up')->assertOk();

    $default = config('database.default');
    config([
        'database.connections.unreachable' => [...config("database.connections.{$default}"), 'host' => '127.0.0.1', 'port' => 1],
        'database.default' => 'unreachable',
    ]);

    try {
        $this->get('/up')->assertServerError();
    } finally {
        config(['database.default' => $default]);
    }
});

it('never caches routes or runs optimize when the container starts', function () {
    $entrypoint = file_get_contents(base_path('docker/entrypoint.sh'));

    // route:cache and optimize break the localized routes (ADR 0001); route:trans:cache is the one.
    expect($entrypoint)
        ->toContain('artisan route:trans:cache')
        ->not->toMatch('/artisan (route:cache|optimize)\b/');
});
