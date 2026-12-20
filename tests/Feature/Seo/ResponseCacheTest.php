<?php

use App\Http\Cache\GuestPageProfile;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;

beforeEach(function () {
    $this->refreshApplicationWithLocale('en');
    $this->grade = demoCatalogue();
    config(['responsecache.enabled' => true]);
});

/** Rename the grade without model events, so the cache is not told. */
function renameQuietly(string $name): void
{
    Product::withoutEvents(fn () => Product::query()->where('slug', '60-70')->firstOrFail()->setTranslation('name', 'en', $name)->save());
}

it('serves guests a stored page until the content is saved', function () {
    $this->get('/en/products/bitumen/60-70')->assertOk()->assertSee('Bitumen 60/70');

    renameQuietly('Quietly renamed');
    $this->get('/en/products/bitumen/60-70')->assertOk()->assertSee('Bitumen 60/70')->assertDontSee('Quietly renamed');

    // A save through the model (as the admin does) empties the cache.
    $this->grade->refresh()->setTranslation('name', 'en', 'Bitumen 60/70 paving')->save();
    $this->get('/en/products/bitumen/60-70')->assertOk()->assertSee('Bitumen 60/70 paving');
});

it('never stores pages for staff', function () {
    $this->actingAs(staff('editor'));

    $this->get('/en/products/bitumen/60-70')->assertOk();
    renameQuietly('Seen by staff at once');
    $this->get('/en/products/bitumen/60-70')->assertOk()->assertSee('Seen by staff at once');
});

it('gives each visitor their own CSRF token on a stored page', function () {
    $first = $this->get('/en/quote')->assertOk()->getContent();
    $firstToken = session()->token();
    expect($first)->toContain($firstToken);

    session()->regenerateToken();
    $second = $this->get('/en/quote')->assertOk()->getContent();

    expect(session()->token())->not->toBe($firstToken)
        ->and($second)->toContain(session()->token())
        ->not->toContain($firstToken)
        ->not->toContain('laravel-responsecache-csrf-token-here');
});

it('skips the cache for a page that shows a one-time message', function () {
    $profile = new GuestPageProfile;
    $request = Request::create('/en/products');
    $request->setLaravelSession($session = new Store('test', new ArraySessionHandler(10)));

    expect($profile->enabled($request))->toBeTrue();

    $session->put('_flash.old', ['toast']);
    expect($profile->enabled($request))->toBeFalse();
});
