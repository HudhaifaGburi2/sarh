<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Livewire\Mechanisms\HandleRequests\HandleRequests;

/*
| Production caches the routes per locale (route:trans:cache, docker/entrypoint.sh), so
| routes/web.php never runs there. These tests cache them the same way and check what the
| tests with fresh routes cannot see. scripts/smoke-quote-form.mjs checks a real image.
|
| Livewire matches the page's route again on every update, among the routes cached for the
| update request's locale, and refuses its default endpoint once the app has its own: the
| endpoint must be the app's route, and the page's route must resolve beside it.
|
| The cache is cleared in `finally`, not afterEach: booting the app again runs afterEach.
*/

it('keeps the page locale in Livewire\'s update endpoint when routes are cached', function (string $locale) {
    Artisan::call('route:trans:cache');

    try {
        $this->refreshApplicationWithLocale($locale);
        $uri = app(HandleRequests::class)->getUpdateUri();
        $routes = app('router')->getRoutes();

        expect(app()->routesAreCached())->toBeTrue()
            ->and($uri)->toStartWith("/{$locale}/livewire-")
            ->and($routes->match(Request::create($uri, 'POST'))->getName())->toBe('livewire.update')
            ->and($routes->match(Request::create("/{$locale}/products", 'GET'))->getName())->toBe('products.index');
    } finally {
        Artisan::call('route:trans:clear');
    }
})->with(['ar', 'en']);

it('keeps the admin\'s Livewire endpoint without a locale when routes are cached', function () {
    Artisan::call('route:trans:cache');

    try {
        $this->tearDown();
        $this->setUp();
        $uri = app(HandleRequests::class)->getUpdateUri();
        $routes = app('router')->getRoutes();

        expect(app()->routesAreCached())->toBeTrue()
            ->and($uri)->toMatch('#^/livewire-[0-9a-f]+/update$#')
            ->and($routes->match(Request::create($uri, 'POST'))->getName())->toBe('livewire.update')
            ->and($routes->match(Request::create('/admin/login', 'GET'))->getName())->toBe('filament.admin.auth.login');
    } finally {
        Artisan::call('route:trans:clear');
    }
});
