<?php

use App\Http\Middleware\CaptureUtm;
use App\Http\Middleware\DriverApp;
use App\Http\Middleware\ProtectStaging;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\UseCloudflareVisitorIp;
use App\Http\Middleware\WhatsAppWebhook;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRedirectFilter;
use Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRoutes;
use Mcamara\LaravelLocalization\Middleware\LaravelLocalizationViewPath;
use Mcamara\LaravelLocalization\Middleware\LocaleCookieRedirect;
use Mcamara\LaravelLocalization\Middleware\LocaleSessionRedirect;
use Sentry\Laravel\Integration;
use Spatie\ResponseCache\Middlewares\CacheResponse;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            // No session and no CSRF token: Meta signs what it sends (App\Http\Middleware\WhatsAppWebhook).
            Route::middleware(WhatsAppWebhook::class)->group(__DIR__.'/../routes/webhooks.php');
            Route::middleware(['web', DriverApp::class])->prefix('api/v1')->name('api.v1.')->group(__DIR__.'/../routes/api.php');
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'localize' => LaravelLocalizationRoutes::class,
            'localizationRedirect' => LaravelLocalizationRedirectFilter::class,
            'localeSessionRedirect' => LocaleSessionRedirect::class,
            'localeCookieRedirect' => LocaleCookieRedirect::class,
            'localeViewPath' => LaravelLocalizationViewPath::class,
            'cacheResponse' => CacheResponse::class,
        ]);

        // Coolify's Traefik proxy reaches the container from the private Docker network. Its
        // X-Forwarded-* headers give the scheme (https) and the address it saw (ADR 0008).
        $middleware->trustProxies(at: ['10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', '127.0.0.1', '::1', 'fc00::/7']);

        // In order: the visitor's address behind Cloudflare, the security headers (on every
        // response, a staging 401 included), then the staging password.
        $middleware->append([UseCloudflareVisitorIp::class, SecurityHeaders::class, ProtectStaging::class]);

        // Staff sign in through the Filament panel.
        $middleware->redirectGuestsTo(fn () => route('filament.admin.auth.login'));

        // The campaign that brought a visitor is kept for their quotation request.
        $middleware->web(append: [CaptureUtm::class]);

        // The "WhatsApp opened" beacon is a signed URL sent with navigator.sendBeacon.
        $middleware->validateCsrfTokens(except: ['quotes/*/opened']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Errors go to Sentry once SENTRY_LARAVEL_DSN is set; nothing is sent before.
        Integration::handles($exceptions);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
