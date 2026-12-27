<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\CatalogueController;
use App\Http\Controllers\ComponentLibraryController;
use App\Http\Controllers\Driver\DriverAppController;
use App\Http\Controllers\MediaShareController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\QuoteController;
use App\Http\Controllers\QuoteOpenedController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\SsoController;
use App\Http\Controllers\WhatsAppReceiptController;
use App\Http\Middleware\DriverApp;
use App\Support\PublicId;
use Illuminate\Support\Facades\Route;
use Mcamara\LaravelLocalization\Facades\LaravelLocalization;
use Spatie\ResponseCache\Middlewares\DoNotCacheResponse;

/*
| Public site. Every page lives under /ar (default) or /en. "/" is redirected to
| /ar by the localeSessionRedirect middleware. Slugs are Latin in both locales.
| Guests get pages from the full-page cache (config/responsecache.php); staff never do.
*/
Route::group([
    'prefix' => LaravelLocalization::setLocale(),
    'middleware' => ['localeSessionRedirect', 'localizationRedirect', 'localeViewPath', 'cacheResponse'],
], function () {
    Route::get('/', [PageController::class, 'home'])->name('home');

    // Catalogue (slugs are Latin in both locales).
    Route::get('products', [CatalogueController::class, 'index'])->name('products.index');
    Route::get('products/{category}', [CatalogueController::class, 'category'])->name('products.category');
    Route::get('products/{category}/{grade}', [CatalogueController::class, 'grade'])->name('products.grade');

    // Quotation requests: "Request quotation" links open the quote sheet; this page is for
    // links opened in a new tab or shared.
    Route::get('quote', QuoteController::class)->name('quote.create');

    // Placeholder pages: real content arrives in delivery step 6.
    Route::get('about', [PageController::class, 'show'])->defaults('page', 'about')->name('about');
    Route::get('quality', [PageController::class, 'show'])->defaults('page', 'quality')->name('quality');
    Route::get('logistics', [PageController::class, 'show'])->defaults('page', 'logistics')->name('logistics');
    Route::get('markets', [PageController::class, 'show'])->defaults('page', 'markets')->name('markets');
    Route::get('contact', [PageController::class, 'show'])->defaults('page', 'contact')->name('contact');
    Route::get('legal/privacy', [PageController::class, 'show'])->defaults('page', 'privacy')->name('legal.privacy');
    Route::get('legal/terms', [PageController::class, 'show'])->defaults('page', 'terms')->name('legal.terms');

    // The account area of merchants, cargo companies, manufacturers and customs brokers, behind
    // the phone sign-in (ADR 0009, ADR 0016). Never cached.
    Route::middleware(DoNotCacheResponse::class)->prefix('account')->group(function (): void {
        Route::get('/', AccountController::class)->name('account');
        Route::get('register', [AccountController::class, 'register'])->name('account.register');
        Route::get('phone', [AccountController::class, 'phone'])->name('account.phone');
        Route::get('with/{provider}', [SsoController::class, 'start'])->name('account.sso');
        Route::post('sign-out', [AccountController::class, 'signOut'])->name('account.sign-out');
        // A company and a customs file stand here with a random code, never with their number (ADR 0032).
        Route::where(['company' => PublicId::PATTERN.'[a-z]', 'clearance' => PublicId::PATTERN, 'side' => '[0-9]+'])->group(function (): void {
            Route::get('{company:code}/trucks/{tracking}', [AccountController::class, 'truck'])->name('account.truck');
            Route::get('{company:code}/trucks/{tracking}/receipt', [AccountController::class, 'receipt'])->name('account.receipt');
            Route::get('{company:code}/clearances/{clearance:public_id}', [AccountController::class, 'clearance'])->name('account.clearance');
            Route::get('{company:code}/clearances/{clearance:public_id}/pack', [AccountController::class, 'customsPackFile'])->name('account.customs-pack');
            Route::get('{company:code}/clearances/{clearance:public_id}/{paper}/{side?}', [AccountController::class, 'customsPaper'])->name('account.customs-paper');
            Route::get('{company:code}/{page}', [AccountController::class, 'page'])->name('account.page');
        });
        // Links sent before that, in WhatsApp messages.
        Route::get('{number}/{rest}', [AccountController::class, 'numbered'])->where(['number' => '[0-9]{1,10}', 'rest' => '[A-Za-z0-9/-]+'])->name('account.numbered');
    });

    // Living design-system documentation: staff only, never indexed.
    Route::get('_components', ComponentLibraryController::class)
        ->middleware(['auth', 'can:view-component-library'])
        ->name('components');
});

/*
| Outside the locale prefix: links that travel in WhatsApp messages, and the browser's
| "WhatsApp opened" beacon (signed, so it needs no CSRF token).
*/
// Back from Google, say. This address is registered there, so it never changes.
Route::get('auth/{provider}/callback', [SsoController::class, 'callback'])->middleware(DoNotCacheResponse::class)->name('sso.callback');

// For search engines: one sitemap per language, and robots.txt (no static file in public/).
Route::get('sitemap.xml', [SitemapController::class, 'index'])->name('sitemap');
Route::get('sitemap-{locale}.xml', [SitemapController::class, 'locale'])->where('locale', '[a-z]{2}')->name('sitemap.locale');
Route::get('robots.txt', [SitemapController::class, 'robots'])->name('robots');

/*
| The driver app (ADR 0009): Arabic at /driver, English at /driver/en, installable from
| both. Its data comes from routes/api.php.
*/
Route::middleware(DriverApp::class)->prefix('driver')->name('driver.')->group(function (): void {
    Route::get('sw.js', [DriverAppController::class, 'serviceWorker'])->name('sw');
    Route::get('manifest-{locale}.webmanifest', [DriverAppController::class, 'manifest'])->whereIn('locale', ['ar', 'en'])->name('manifest');
    Route::get('{locale?}', [DriverAppController::class, 'show'])->whereIn('locale', ['ar', 'en'])->name('app');
});

Route::get('m/{hash}', MediaShareController::class)->where('hash', '[0-9A-Za-z]{5,24}')->name('media.share');
Route::post('quotes/{quote}/opened', QuoteOpenedController::class)
    ->middleware(['signed', 'throttle:30,1'])
    ->name('quotes.opened');

// The photo of a delivery receipt, for Meta to send to the merchant. Signed, for an hour.
Route::get('whatsapp/receipts/{paper}', WhatsAppReceiptController::class)
    ->middleware(['signed:relative', 'throttle:60,1'])
    ->name('whatsapp.receipt');
