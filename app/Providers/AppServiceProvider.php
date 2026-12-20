<?php

namespace App\Providers;

use App\Models\User;
use App\WhatsApp\WaMeChannel;
use App\WhatsApp\WhatsAppChannel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Mcamara\LaravelLocalization\Traits\LoadsTranslatedCachedRoutes;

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
    }
}
