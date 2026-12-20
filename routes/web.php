<?php

use App\Http\Controllers\CatalogueController;
use App\Http\Controllers\ComponentLibraryController;
use App\Http\Controllers\PageController;
use Illuminate\Support\Facades\Route;
use Mcamara\LaravelLocalization\Facades\LaravelLocalization;

/*
| Public site. Every page lives under /ar (default) or /en. "/" is redirected to
| /ar by the localeSessionRedirect middleware. Slugs are Latin in both locales.
*/
Route::group([
    'prefix' => LaravelLocalization::setLocale(),
    'middleware' => ['localeSessionRedirect', 'localizationRedirect', 'localeViewPath'],
], function () {
    Route::get('/', [PageController::class, 'home'])->name('home');

    // Catalogue (slugs are Latin in both locales).
    Route::get('products', [CatalogueController::class, 'index'])->name('products.index');
    Route::get('products/{category}', [CatalogueController::class, 'category'])->name('products.category');
    Route::get('products/{category}/{grade}', [CatalogueController::class, 'grade'])->name('products.grade');

    // Placeholder pages: real content arrives in delivery steps 5 and 6.
    Route::get('quote', [PageController::class, 'show'])->defaults('page', 'quote')->name('quote.create');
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
