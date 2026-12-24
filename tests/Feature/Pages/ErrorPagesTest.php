<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

it('answers an unknown address in the language of the address, with a way home', function (string $path, string $locale, string $home) {
    $this->get($path)->assertNotFound()
        ->assertSee('<html lang="'.$locale.'"', false)
        ->assertSee(__('errors.404.title', [], $locale))
        ->assertSee('href="'.url($home).'"', false);
})->with([
    'Arabic' => ['/ar/no-such-page', 'ar', 'ar'],
    'English' => ['/en/no-such-page', 'en', 'en'],
    'no language' => ['/no-such-page', 'ar', 'ar'],
    'driver app' => ['/driver/en/no-such-page', 'en', 'driver/en'],
]);

it('has a page in both languages for each error', function (int $status) {
    foreach (['ar', 'en'] as $locale) {
        Route::get("/{$locale}/_test/error", fn () => abort($status));
        $this->get("/{$locale}/_test/error")->assertStatus($status)->assertSee(__("errors.{$status}.title", [], $locale))->assertDontSee('errors.');
    }
})->with([403, 419, 429, 500, 503]);

it('shows the error page when the database is away', function () {
    config(['app.debug' => false]);
    Route::get('/ar/_test/broken', fn () => throw new RuntimeException('secret detail'));
    DB::shouldReceive('connection')->never();

    $this->get('/ar/_test/broken')->assertInternalServerError()->assertSee(__('errors.500.title', [], 'ar'))->assertDontSee('secret detail');
});
