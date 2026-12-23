<?php

namespace App\Providers\Filament;

use App\Filament\Support\InitialsAvatarProvider;
use App\Http\Controllers\Admin\CustomsFileController;
use App\Http\Controllers\Admin\DriverDocumentController;
use App\Http\Controllers\Admin\ShipmentPaperController;
use App\Http\Controllers\Admin\SwitchAdminLanguageController;
use App\Http\Middleware\EnsureStaffTwoFactor;
use App\Http\Middleware\SetAdminLocale;
use App\Support\BrandTokens;
use Filament\Actions\Action;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\FontProviders\LocalFontProvider;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Vite;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use LaraZeus\SpatieTranslatable\SpatieTranslatablePlugin;

class AdminPanelProvider extends PanelProvider
{
    public function boot(): void
    {
        // A switch in a table saves at once and, unlike a button, asks no policy by itself.
        ToggleColumn::configureUsing(fn (ToggleColumn $column): ToggleColumn => $column
            ->disabled(fn (Model $record): bool => ! (auth()->user()?->can('update', $record) ?? false)));
    }

    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->profile(isSimple: false)
            // New quotation requests arrive in the bell (App\Listeners\NotifyStaff).
            ->databaseNotifications()
            ->databaseNotificationsPolling('30s')
            // Required for owner and admin; EnsureStaffTwoFactor applies it per role.
            ->multiFactorAuthentication([AppAuthentication::make()->recoverable()], isRequired: true)
            ->multiFactorAuthenticationRequiredMiddlewareName(EnsureStaffTwoFactor::class)
            ->brandName(config('sarh.short_name.en'))
            ->brandLogo(fn (): string => Vite::asset('resources/images/logos/horizontal-ar-color.svg'))
            ->darkModeBrandLogo(fn (): string => Vite::asset('resources/images/logos/horizontal-ar-reverse.svg'))
            ->brandLogoHeight('2.75rem')
            ->favicon(asset('favicon.svg'))
            ->font(
                'IBM Plex Sans Arabic',
                url: fn (): string => Vite::asset('resources/css/admin-fonts.css'),
                provider: LocalFontProvider::class,
            )
            // Colours come from resources/css/tokens.css, never from hex values here.
            ->defaultAvatarProvider(InitialsAvatarProvider::class)
            ->colors([
                'primary' => Color::hex(BrandTokens::get('amber-500')),
                // Filament makes a vivid scale of any hex value: from navy-500 all small text turned
                // sky blue, too pale to read. Slate is its quiet scale nearest to our navy.
                'gray' => Color::Slate,
                'info' => Color::hex(BrandTokens::get('teal-600')),
                'success' => Color::hex(BrandTokens::get('success')),
                'warning' => Color::hex(BrandTokens::get('amber-600')),
                'danger' => Color::hex(BrandTokens::get('danger')),
            ])
            // Content is edited one language at a time, Arabic first; the choice is remembered.
            ->plugin(SpatieTranslatablePlugin::make()->defaultLocales(['ar', 'en'])->persist())
            // Interface language (Arabic by default), switched from the user menu.
            ->authenticatedRoutes(function (): void {
                Route::get('language/{locale}', SwitchAdminLanguageController::class)->name('language');
                Route::get('drivers/{driver}/documents/{document}', DriverDocumentController::class)
                    ->middleware(EnsureStaffTwoFactor::class)->name('driver-document');
                Route::get('shipment-papers/{paper}', ShipmentPaperController::class)
                    ->middleware(EnsureStaffTwoFactor::class)->name('shipment-paper');
                Route::get('customs-papers/{paper}', [CustomsFileController::class, 'paper'])
                    ->middleware(EnsureStaffTwoFactor::class)->name('customs-paper');
                Route::get('customs-clearances/{clearance}/pack', [CustomsFileController::class, 'pack'])
                    ->middleware(EnsureStaffTwoFactor::class)->name('customs-pack');
            })
            ->userMenuItems([
                'language' => Action::make('language')
                    ->label(fn (): string => __('admin.language.switch'))
                    ->icon(Heroicon::OutlinedLanguage)
                    ->url(fn (): string => route('filament.admin.language', app()->getLocale() === 'ar' ? 'en' : 'ar')),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                AccountWidget::class,
            ])
            // The queue dashboard (config/horizon.php), next to Backups for those who run the server.
            ->navigationItems([
                NavigationItem::make('horizon')
                    ->label(fn (): string => __('admin.health.horizon'))
                    ->url(fn (): string => url(config('horizon.path')), shouldOpenInNewTab: true)
                    ->icon(Heroicon::OutlinedQueueList)
                    ->group(fn (): string => __('quote.settings.nav_group'))
                    ->sort(96)
                    ->visible(fn (): bool => auth()->user()?->can('operations.manage') ?? false),
            ])
            ->middleware([
                DisableBladeIconComponents::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                AuthenticateSession::class,
                SubstituteBindings::class,
                DispatchServingFilamentEvent::class,
            ])
            ->middleware([SetAdminLocale::class], isPersistent: true)
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
