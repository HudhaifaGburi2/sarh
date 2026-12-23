<?php

/*
 * A trip on a bad line: answers that are not ours, a line that hangs, a phone that closes the
 * app's store or puts its clock right. No step or photo may be lost (docs/adr/0015, 2).
 */

use App\Drivers\ReviewDriver;
use App\Enums\DriverStatus;
use App\Enums\ShipmentStatus;
use App\Models\Driver;
use App\Models\Product;
use App\Models\Shipment;

/** The app's own state. */
const DRIVER_APP = '[...document.querySelectorAll("[x-data]")].map((part) => part._x_dataStack?.[0]).find((data) => data && "waiting" in data)';

beforeEach(function (): void {
    config(['sarh.features.driver_app' => true]);
    demoCatalogue();
    fakePaperReader();
    $driver = Driver::factory()->complete(DriverStatus::Approved)->create(['reading_consent_at' => now()]);
    $this->trip = Shipment::factory()->driven(ShipmentStatus::Assigned, $driver)
        ->create(['product_id' => Product::query()->where('slug', '60-70')->value('id')])->load('driver.user');
    $this->actingAs($driver->user);
});

/** Everything the phone sends is answered by somebody else, as by a proxy, until phoneOnline(). */
function answeredBy(mixed $page, int $status, string $body): mixed
{
    $answer = json_encode($body).", { status: {$status} }";
    $page->script("(() => { window.realFetch ??= window.fetch; window.fetch = async (url, options) => options.method === 'POST' ? new Response({$answer}) : window.realFetch(url, options); })()");

    return $page;
}

it('keeps a step until we have answered it, whatever stands between us', function (int $status, string $body) {
    $page = answeredBy(driverAt('trip'), $status, $body)->click('[data-step]')->wait(1)
        ->assertPresent('[data-status="at_loading"]')->assertVisible('[data-unsent]')->assertMissing('[data-notice]:not([style*="none"])');
    expect($this->trip->refresh()->status)->toBe(ShipmentStatus::Assigned);

    phoneOnline($page)->wait(2)->assertPresent('[data-status="at_loading"]')->assertMissing('[data-unsent]:not([style*="none"])');
    expect($this->trip->refresh()->status)->toBe(ShipmentStatus::AtLoading);
})->with([
    'an upload that took too long' => [408, '<html>Request Timeout</html>'],
    'a firewall' => [403, '<html>Checking your browser</html>'],
    'a page that is not ours' => [200, '<html>Welcome</html>'],
    'too many at once' => [429, '{"message":"Too Many Attempts."}'],
    'a server in trouble' => [502, '<html>Bad Gateway</html>'],
]);

it('keeps the steps of a driver we have stopped, and says why the app is closed', function () {
    $page = driverAt('trip');
    app(ReviewDriver::class)->suspend($this->trip->driver, staff('admin'), 'مراجعة');
    $this->actingAs($this->trip->driver->user->fresh());
    $page->click('[data-step]')->wait(1.5)->assertVisible('[data-view="phone"]')->assertSee(__('account.errors.not_allowed', locale: 'ar'));

    app(ReviewDriver::class)->approve($this->trip->driver->refresh(), staff('admin'));
    $this->actingAs($this->trip->driver->user->refresh());
    driverAt('trip', 'ar', $page)->wait(1);
    expect($this->trip->refresh()->status)->toBe(ShipmentStatus::AtLoading);
});

it('gives up on a line that hangs and sends again', function () {
    $page = driverAt('trip');
    // Half a minute is long for a test: here time runs out sooner.
    $page->script('(() => { const real = AbortSignal.timeout.bind(AbortSignal); AbortSignal.timeout = (time) => real(time / 30); window.realFetch = window.fetch; window.fetch = (url, { signal }) => new Promise((resolve, reject) => { signal?.addEventListener("abort", () => reject(signal.reason)); }); })()');
    $page->click('[data-step]')->wait(2)->assertPresent('[data-status="at_loading"]')->assertVisible('[data-unsent]');
    phoneOnline($page)->wait(2)->assertMissing('[data-unsent]:not([style*="none"])');
    expect($this->trip->refresh()->status)->toBe(ShipmentStatus::AtLoading);
});

it('shows the trip it knows when the app is opened on a line that hangs', function () {
    $page = driverAt('trip');
    $page->script('(() => { const app = '.DRIVER_APP.'; window.fetch = () => new Promise(() => {}); app.me = null; app.view = "loading"; app.load(); })()');
    $page->wait(1)->assertScript(DRIVER_APP.'.view', 'loading')->wait(4)->assertVisible('[data-view="trip"]')->assertPresent('[data-status="assigned"]')->assertNoJavaScriptErrors();
});

it('keeps a step on the phone also after the browser closed the store', function () {
    $page = phoneOffline(driverAt('trip'));
    $page->script('(() => { const real = IDBDatabase.prototype.transaction; let closed = null; IDBDatabase.prototype.transaction = function (...given) { closed ??= this; if (closed === this) throw new DOMException("closing", "InvalidStateError"); return real.apply(this, given); }; })()');
    $page->click('[data-step]')->wait(1)->assertPresent('[data-status="at_loading"]');

    // Closed and opened again: only what is in the store is left.
    driverAt('trip', 'ar', $page)->wait(1);
    expect($this->trip->refresh()->status)->toBe(ShipmentStatus::AtLoading);
});

it('sends the steps in the order they were pressed, also when the phone put its clock back', function () {
    $page = phoneOffline(driverAt('trip'))->click('[data-step]')->wait(0.8);
    $page->script('(() => { const Real = Date; const slow = () => Real.now() - 3 * 36e5; window.Date = class extends Real { constructor(...given) { given.length ? super(...given) : super(slow()); } static now() { return slow(); } }; })()');
    $page->attach('[data-take-certificate]', resource_path('images/source/placeholder-horizon.jpg'))->wait(1.5)->click('[data-step]')->wait(0.8);
    $order = $page->script(DRIVER_APP.'.waiting.map(({ name }) => name)');
    phoneOnline($page)->wait(3);
    expect($order)->toBe(['at_loading', 'certificate', 'at_border'])->and($this->trip->refresh()->status)->toBe(ShipmentStatus::AtBorder);
});
