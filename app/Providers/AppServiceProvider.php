<?php

namespace App\Providers;

use App\Models\User;
use App\WhatsApp\WaMeChannel;
use App\WhatsApp\WhatsAppChannel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Mcamara\LaravelLocalization\Traits\LoadsTranslatedCachedRoutes;
use Spatie\LaravelSettings\Events\SettingsSaved;
use Spatie\ResponseCache\Facades\ResponseCache;

class AppServiceProvider extends ServiceProvider
{
    use LoadsTranslatedCachedRoutes;

    public function register(): void
    {
        // wa.me links today; a WhatsApp Cloud API channel can replace it later (ADR 0005).
        $this->app->bind(WhatsAppChannel::class, WaMeChannel::class);
    }

    public function boot(): void
    {
        // Localized routes must be cached with `php artisan route:trans:cache`,
        // never `route:cache` or `optimize` (they 404 every localized URL).
        RouteServiceProvider::loadCachedRoutesUsing(fn () => $this->loadCachedRoutes());

        // Catch N+1 queries everywhere except production.
        Model::preventLazyLoading(! $this->app->isProduction());

        Gate::define('view-component-library', fn (User $user): bool => $user->isStaff());

        // The script bundle loads after the stylesheet, fonts and the first image: nothing on
        // the first screen waits for it (ADR 0007). The preload tags only repeated the
        // stylesheet and script tags that follow them.
        Vite::useScriptTagAttributes(['fetchpriority' => 'low']);
        Vite::usePreloadTagAttributes(fn (): false => false);

        // Company and sales settings appear on every public page (footer, contact, WhatsApp).
        Event::listen(SettingsSaved::class, fn () => ResponseCache::clear());
    }
}
