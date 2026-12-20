<?php

use App\Http\Controllers\CatalogueController;
use App\Http\Controllers\ComponentLibraryController;
use App\Http\Controllers\MediaShareController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\QuoteController;
use App\Http\Controllers\QuoteOpenedController;
use App\Http\Controllers\SitemapController;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Mcamara\LaravelLocalization\Facades\LaravelLocalization;

/*
| Livewire's update endpoint carries the locale like the pages (/ar/livewire-…/update).
| Livewire matches the page's route again on every update, and localized routes exist only
| under the request's locale prefix: without it, every update from a public page is a 404.
| Admin pages have no locale segment, so their endpoint keeps the plain path.
*/
Livewire::setUpdateRoute(fn ($handle, $path) => Route::post($path, $handle)
    ->middleware('web')
    ->prefix(LaravelLocalization::setLocale()));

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

    // Living design-system documentation: staff only, never indexed.
    Route::get('_components', ComponentLibraryController::class)
        ->middleware(['auth', 'can:view-component-library'])
        ->name('components');
});

/*
| Outside the locale prefix: links that travel in WhatsApp messages, and the browser's
| "WhatsApp opened" beacon (signed, so it needs no CSRF token).
*/
// For search engines: one sitemap per language, and robots.txt (no static file in public/).
Route::get('sitemap.xml', [SitemapController::class, 'index'])->name('sitemap');
Route::get('sitemap-{locale}.xml', [SitemapController::class, 'locale'])->where('locale', '[a-z]{2}')->name('sitemap.locale');
Route::get('robots.txt', [SitemapController::class, 'robots'])->name('robots');

Route::get('m/{hash}', MediaShareController::class)->where('hash', '[0-9A-Za-z]{5,24}')->name('media.share');
Route::post('quotes/{quote}/opened', QuoteOpenedController::class)
    ->middleware(['signed', 'throttle:30,1'])
    ->name('quotes.opened');
