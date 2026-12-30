<?php

namespace App\Providers;

use App\Drivers\Reading\PaperReader;
use App\Drivers\Reading\PythonPaperReader;
use App\Loads\GroupLink;
use App\Models\User;
use App\PhoneLogin\ChatOtpChannel;
use App\PhoneLogin\LogOtpChannel;
use App\PhoneLogin\OtpChannel;
use App\PhoneLogin\WhatsAppOtpChannel;
use App\Support\CatalogueMenu;
use App\WhatsApp\Bot\Bot;
use App\WhatsApp\Bot\Factory;
use App\WhatsApp\Bot\Guide;
use App\WhatsApp\Bot\Loads;
use App\WhatsApp\Bot\Merchant;
use App\WhatsApp\Bot\Quote;
use App\WhatsApp\Bot\Registration;
use App\WhatsApp\Bot\SignInCode;
use App\WhatsApp\Bot\Trip;
use App\WhatsApp\BotLink;
use App\WhatsApp\Cloud\CloudApi;
use App\WhatsApp\Cloud\Simulator;
use App\WhatsApp\Gateway;
use App\WhatsApp\Messenger;
use App\WhatsApp\WaMeChannel;
use App\WhatsApp\WhatsAppChannel;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider;
use Illuminate\Mail\Markdown;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
use Mcamara\LaravelLocalization\Facades\LaravelLocalization;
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

        // How sign-in codes reach drivers and merchants (ADR 0009).
        $this->app->bind(OtpChannel::class, fn (): OtpChannel => match (config('sarh.phone_login.channel')) {
            'log' => new LogOtpChannel,
            'chat' => new ChatOtpChannel,
            default => app(WhatsAppOtpChannel::class),
        });

        // Meta's Cloud API, or the simulator outside production (ADR 0011).
        $this->app->bind(Gateway::class, fn (): Gateway => Simulator::isOn() ? new Simulator : new CloudApi);
        $this->app->bind(Bot::class, fn (Application $app): Bot => new Bot($app->make(Messenger::class), [$app->make(SignInCode::class), $app->make(Quote::class), $app->make(Factory::class), $app->make(Guide::class), $app->make(Merchant::class), $app->make(Trip::class), $app->make(Loads::class), $app->make(Registration::class)]));
        $this->app->bind(GroupLink::class, BotLink::class);

        // Who reads a driver's paper from a photo (ADR 0010).
        $this->app->bind(PaperReader::class, PythonPaperReader::class);
    }

    public function boot(): void
    {
        // Localized routes must be cached with `php artisan route:trans:cache`,
        // never `route:cache` or `optimize` (they 404 every localized URL).
        RouteServiceProvider::loadCachedRoutesUsing(fn () => $this->loadCachedRoutes());

        // Livewire's update endpoint carries the locale like the pages (/ar/livewire-…/update).
        // Livewire matches the page's route again on every update, and the localized routes
        // exist only under the request's locale prefix: without it, every update from a public
        // page is a 404. Admin pages have no locale segment, so theirs keeps the plain path.
        // Registered here, not in routes/web.php: cached routes never run the routes file, and
        // Livewire would fall back to its endpoint without the locale (tests/Feature/Operations/
        // CachedRoutesTest.php).
        Livewire::setUpdateRoute(fn ($handle, string $path) => Route::post($path, $handle)
            ->middleware('web')
            ->prefix((string) LaravelLocalization::setLocale()));

        // Catch N+1 queries everywhere except production.
        Model::preventLazyLoading(! $this->app->isProduction());

        Gate::define('view-component-library', fn (User $user): bool => $user->isStaff());

        // The script bundle loads after the stylesheet, fonts and the first image: nothing on
        // the first screen waits for it (ADR 0007). The preload tags only repeated the
        // stylesheet and script tags that follow them.
        Vite::useScriptTagAttributes(['fetchpriority' => 'low']);
        Vite::usePreloadTagAttributes(fn (): false => false);

        // What a visitor writes in the quotation form is text in our e-mail, never a link of theirs.
        Markdown::withSecuredEncoding();

        // Company and sales settings appear on every public page (footer, contact, WhatsApp, the products that are sold).
        Event::listen(SettingsSaved::class, function (): void {
            CatalogueMenu::flush();
            ResponseCache::clear();
        });
    }
}
