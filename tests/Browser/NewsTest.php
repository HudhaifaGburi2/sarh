<?php

/*
 * Working without internet, the driver's news, the question before the phone may ring, and
 * the office's map of trucks. Screenshots for docs/screenshots/step-16 land in
 * tests/Browser/Screenshots. Every name and number here is invented.
 */

use App\Enums\DriverStatus;
use App\Enums\NewsKind;
use App\Enums\ShipmentPaperKind;
use App\Enums\ShipmentStatus;
use App\Filament\Pages\TruckMap;
use App\Filament\Resources\Shipments\ShipmentResource;
use App\Models\Driver;
use App\Models\Product;
use App\Models\Shipment;
use App\Models\Site;
use App\Notifications\DriverNews;
use App\Shipments\CancelShipment;
use App\Shipments\Journal;
use App\Shipments\RecordPosition;
use App\Support\Origin;
use App\Support\Position;
use Illuminate\Support\Facades\Queue;
use Minishlink\WebPush\VAPID;

const PAPER_PHOTO = 'images/source/placeholder-horizon.jpg';

beforeEach(function (): void {
    config(['sarh.features.driver_app' => true]);
    demoCatalogue();
    fakePaperReader();
});

/** @param array<string, mixed> $with */
function roadOf(ShipmentStatus $status = ShipmentStatus::Assigned, array $with = [], string $name = 'سائق تجريبي أول المثال'): Shipment
{
    $driver = Driver::factory()->complete(DriverStatus::Approved)->create(['full_name' => $name, 'reading_consent_at' => now()]);

    return Shipment::factory()->driven($status, $driver)->create([
        'loading_site_id' => Site::factory()->create(['name' => 'معمل بيجي التجريبي', 'city' => 'بيجي'])->id,
        'product_id' => Product::query()->where('slug', '60-70')->value('id'), 'driver_fee' => 1250, ...$with,
    ])->load('driver.user');
}

it('drives the whole trip without internet and sends it all afterwards', function (string $locale) {
    $trip = roadOf();
    $this->actingAs($trip->driver->user);
    $page = driverAt('trip', $locale)->assertPresent('[data-status="assigned"]')->assertMissing('[data-unsent]:not([style*="none"])');

    phoneOffline($page)->click('[data-step]')->wait(0.8)->assertPresent('[data-status="at_loading"]')->assertPresent('[data-certificate="wanted"]')->assertVisible('[data-unsent]');
    driverScreen($page, "driver-offline-{$locale}-mobile");
    $page->attach('[data-take-certificate]', resource_path(PAPER_PHOTO))->wait(1.5)->assertPresent('[data-certificate="unsent"]')->assertVisible('[data-step]');
    driverScreen($page, "driver-offline-certificate-{$locale}-mobile");
    foreach (['at_border', 'in_transit', 'arrived'] as $step) {
        $page->click('[data-step]')->wait(0.6)->assertPresent("[data-status=\"{$step}\"]");
    }
    $page->attach('[data-take-receipt]', resource_path(PAPER_PHOTO))->wait(1.5)->assertVisible('[data-over]')->assertMissing('[data-receipt]');
    driverScreen($page, "driver-offline-over-{$locale}-mobile");
    expect($trip->refresh()->status)->toBe(ShipmentStatus::Assigned)->and($trip->papers()->count())->toBe(0);

    // Nobody can leave with steps that would be lost.
    $page->click('[data-tab="file"]')->wait(0.4)->click('[data-sign-out]')->wait(0.8)->assertSee(__('driver.unsent_first', locale: $locale));

    $page->click('[data-tab="trip"]')->wait(0.4);
    phoneOnline($page)->wait(5)->assertPresent('[data-view="pay"]')->assertVisible('[data-thanks]');
    $trip->refresh();
    expect($trip->status)->toBe(ShipmentStatus::Delivered)
        ->and($trip->papers()->reorder('id')->pluck('kind')->all())->toBe([ShipmentPaperKind::Certificate, ShipmentPaperKind::Receipt])
        ->and($trip->events()->whereNotNull('to_status')->orderBy('id')->pluck('to_status')->map->value->intersect(['at_loading', 'at_border', 'in_transit', 'arrived', 'delivered'])->values()->all())
        ->toBe(['at_loading', 'at_border', 'in_transit', 'arrived', 'delivered']);
})->with(['ar', 'en']);

it('keeps what was not sent when the app is closed, and tells the driver when we refuse it', function () {
    $trip = roadOf();
    $this->actingAs($trip->driver->user);
    $page = driverAt('trip');
    phoneOffline($page)->click('[data-step]')->wait(0.8)->assertPresent('[data-status="at_loading"]');

    // Opened again with internet: sent by itself, with the time it happened.
    driverAt('trip', 'ar', $page)->wait(1)->assertPresent('[data-status="at_loading"]')->assertMissing('[data-unsent]:not([style*="none"])');
    expect($trip->refresh()->status)->toBe(ShipmentStatus::AtLoading);

    // The office cancelled the trip meanwhile.
    phoneOffline($page)->attach('[data-take-certificate]', resource_path(PAPER_PHOTO))->wait(1.5)->assertPresent('[data-certificate="unsent"]');
    app(CancelShipment::class)($trip, Origin::staff(staff('admin')), 'توقف المصنع');
    phoneOnline($page)->wait(3)->assertPresent('[data-no-trip]')->assertVisible('[data-notice]')->assertNoJavaScriptErrors();
    expect($trip->papers()->count())->toBe(0);
});

it('keeps a step when something else answers in our place', function (string $answer) {
    $trip = roadOf();
    $this->actingAs($trip->driver->user);
    $page = driverAt('trip');
    // The sign-in page of a café's Wi-Fi, a proxy without its server, or an answer cut off on the way.
    $page->script("(() => { window.realFetch = window.fetch; window.fetch = async () => {$answer}; })()");
    $page->click('[data-step]')->wait(1)->assertPresent('[data-status="at_loading"]')->assertVisible('[data-unsent]');

    phoneOnline($page)->wait(2)->assertMissing('[data-unsent]:not([style*="none"])')->assertNoJavaScriptErrors();
    expect($trip->refresh()->status)->toBe(ShipmentStatus::AtLoading);
})->with([
    'a page' => 'new Response("<html>Wi-Fi</html>", { headers: { "Content-Type": "text/html" } })',
    'not found' => 'new Response("404 page not found", { status: 404 })',
    'half an answer' => 'new Response("{\"data\":", { headers: { "Content-Type": "application/json" } })',
]);

it('shows what the phone keeps when it has bars and nothing gets through', function () {
    $trip = roadOf();
    $this->actingAs($trip->driver->user);
    $page = driverAt('trip')->assertPresent('[data-status="assigned"]');

    // Opened again: we never answer.
    $page->script(<<<'JS'
        (() => {
            const app = document.querySelector('[x-data^=driverApp]')._x_dataStack[0];
            Object.assign(app, { me: null, kept: null, trip: null, loads: null, view: 'loading' });
            window.realFetch = window.fetch;
            window.fetch = () => new Promise(() => {});
            app.load();
        })()
        JS);
    $page->wait(6)->assertPresent('[data-status="assigned"]')->assertSeeIn('[data-site="from"]', 'معمل بيجي التجريبي')->assertVisible('[data-offline]');
    $page->click('[data-tab="home"]')->wait(0.5)->assertMissing('[data-view="home"] .animate-spin');

    phoneOnline($page)->wait(1.5)->assertMissing('[data-offline]')->assertNoJavaScriptErrors();
});

it('opens on a phone with no room left', function () {
    $trip = roadOf();
    $this->actingAs($trip->driver->user);
    $page = driverAt('trip');
    $page->script(<<<'JS'
        (() => {
            const app = document.querySelector('[x-data^=driverApp]')._x_dataStack[0];
            Storage.prototype.setItem = () => { throw new DOMException('full', 'QuotaExceededError'); };
            Object.assign(app, { me: null, kept: null, trip: null, view: 'loading' });
            app.load();
        })()
        JS);
    $page->wait(1.5)->assertPresent('[data-status="assigned"]')->click('[data-step]')->wait(1.5)->assertPresent('[data-status="at_loading"]')->assertNoJavaScriptErrors();
    expect($trip->refresh()->status)->toBe(ShipmentStatus::AtLoading);
});

it('opens the page the phone keeps when ours does not arrive whole', function (string $answer, string $shown) {
    $trip = roadOf();
    $this->actingAs($trip->driver->user);
    // The service worker's own function, with an answer we choose.
    $page = driverAt('')->script(<<<JS
        (async () => {
            const code = await (await window.fetch('/driver/sw.js')).text();
            const worker = { addEventListener() {}, location };
            const caches = { match: async () => new Response('kept') };
            const fetch = async (request, { signal } = {}) => {$answer};
            const page = new Function('self', 'caches', 'fetch', code.replace('PAGE_WAIT = 4000', 'PAGE_WAIT = 300') + '; return page;')(worker, caches, fetch);
            return Promise.race([page(new Request('/driver')).then((response) => response.text()), new Promise((done) => { setTimeout(() => done('nothing'), 2000); })]);
        })()
        JS);
    expect($page)->toBe($shown);
})->with([
    'whole' => ['new Response("new")', 'new'],
    'cut off halfway' => ['new Response(new ReadableStream({ start(body) { body.enqueue(new TextEncoder().encode("<html>")); signal.onabort = () => body.error(signal.reason); } }))', 'kept'],
    'no server behind the proxy' => ['new Response("404 page not found", { status: 404 })', 'kept'],
    'a password asked for' => ['new Response("Staging", { status: 401 })', 'Staging'],
]);

it('sends the steps in the order they happened when the phone puts its clock back', function () {
    $trip = roadOf(ShipmentStatus::Loaded);
    $this->actingAs($trip->driver->user);
    $page = phoneOffline(driverAt('trip'))->click('[data-step]')->wait(0.6)->assertPresent('[data-status="at_border"]');
    $page->script('(() => { const now = Date.now; Date.now = () => now() - 864e5; })()');
    $page->click('[data-step]')->wait(0.6)->assertPresent('[data-status="in_transit"]');

    phoneOnline($page)->wait(2.5)->assertPresent('[data-status="in_transit"]');
    expect($trip->events()->whereNotNull('to_status')->orderBy('id')->pluck('to_status')->map->value->intersect(['at_border', 'in_transit'])->values()->all())->toBe(['at_border', 'in_transit']);
});

it('does not sign a driver out long after they asked', function () {
    $trip = roadOf();
    $this->actingAs($trip->driver->user);
    $page = phoneOffline(driverAt('trip'))->click('[data-step]')->wait(0.6)->assertPresent('[data-status="at_loading"]')->click('[data-tab="file"]')->wait(0.3);
    // The network takes the step and never answers.
    $page->script('(() => { window.fetch = () => new Promise(() => {}); })()');
    $page->click('[data-sign-out]')->wait(9)->assertSee(__('driver.unsent_first', locale: 'ar'))->assertPresent('[data-view="file"]');
});

it('goes back to the heading after a step, for who listens to the screen', function () {
    $trip = roadOf(ShipmentStatus::Loaded);
    $this->actingAs($trip->driver->user);
    driverAt('trip')->click('[data-step]')->wait(1.5)->assertPresent('[data-status="at_border"]')->assertScript('document.activeElement.matches("[data-trip-status]")', true);
});

it('shows the step that was just sent, not the trip as it was asked for before', function () {
    $trip = roadOf();
    $this->actingAs($trip->driver->user);
    $page = phoneOffline(driverAt('trip'))->click('[data-step]')->wait(0.8)->assertPresent('[data-status="at_loading"]');

    // As when the app opens: it knows no trip yet. The trip is answered first, then the step, and the loads last.
    $page->script(<<<'JS'
        (() => {
            const app = [...document.querySelectorAll('[x-data]')].map((part) => part._x_dataStack?.[0]).find((data) => data && 'waiting' in data);
            const late = (time) => new Promise((resolve) => { setTimeout(resolve, time); });
            window.fetch = async (url, options) => {
                if (options.method === 'POST') await late(400);
                const answer = await window.realFetch(url, options);
                if (String(url).endsWith('/loads')) await late(1500);
                return answer;
            };
            app.kept = null;
            app.refreshWork();
        })()
        JS);
    $page->wait(3)->assertPresent('[data-status="at_loading"]')->assertMissing('[data-unsent]:not([style*="none"])')->assertNoJavaScriptErrors();
    expect($trip->refresh()->status)->toBe(ShipmentStatus::AtLoading);
});

it('shows the news and goes to what it is about', function (string $locale) {
    $trip = roadOf(ShipmentStatus::AtLoading);
    $driver = $trip->driver;
    $road = fn (string $locale): array => ['product' => $trip->product->localized('name', $locale)->text, 'from' => 'بيجي', 'to' => 'عمّان'];
    $this->travel(-2)->days();
    DriverNews::tell($driver, NewsKind::Approved);
    $driver->user->unreadNotifications()->update(['read_at' => now()]);
    $this->travelBack();
    DriverNews::tell($driver, NewsKind::TripGiven, '#trip', $road);

    $this->actingAs($driver->user);
    $page = driverAt('', $locale)->assertPresent('[data-bell][data-unread="1"]');
    driverScreen($page, "driver-bell-{$locale}-mobile");
    $page->click('[data-bell]')->wait(1.2)->assertPresent('[data-news="trip_given"][data-new="true"]')->assertPresent('[data-news="approved"]:not([data-new])')->assertPresent('[data-bell][data-unread="0"]');
    driverScreen($page, "driver-news-{$locale}-mobile");
    $page->click('[data-news="trip_given"]')->wait(0.8)->assertPresent('[data-view="trip"]');
    expect($driver->user->unreadNotifications()->count())->toBe(0);
    $page->click('[data-bell]')->wait(1)->resize(1440, 900)->wait(0.3);
    driverScreen($page, "driver-news-{$locale}-desktop");
})->with(['ar', 'en']);

it('asks before the phone may ring, and not again for a week', function (string $locale) {
    config(['webpush.vapid.public_key' => VAPID::createVapidKeys()['publicKey']]);
    $driver = Driver::factory()->complete(DriverStatus::Approved)->create();
    $this->actingAs($driver->user);
    // A browser without a screen refuses notifications from the start: play one that has not been asked.
    $page = driverAt('', $locale);
    $page->script('(() => { Object.defineProperty(Notification, "permission", { get: () => window.answer ?? "default" }); Notification.requestPermission = async () => (window.answer = "denied"); document.querySelector("[x-data^=driverApp]")._x_dataStack[0].offerPush(); })()');
    $page->wait(0.3)->assertVisible('[data-view="home"] [data-push="ask"]');
    driverScreen($page, "driver-push-{$locale}-mobile");
    $page->click('[data-push-later]')->wait(0.3)->assertMissing('[data-view="home"] [data-push]')->assertScript('Number(localStorage.getItem("sarh.driver.push-later")) > 0', true);

    // "My file" keeps the button, and says how to go on after a no to the browser.
    $page->click('[data-tab="file"]')->wait(0.5)->assertVisible('[data-push="later"] [data-push-yes]')->click('[data-push-yes]')->wait(0.3)
        ->assertVisible('[data-push="blocked"]')->assertSee(__('news.push.blocked', locale: $locale))->assertNoJavaScriptErrors();
})->with(['ar', 'en']);

it('says so when this phone cannot ring', function () {
    config(['webpush.vapid.public_key' => VAPID::createVapidKeys()['publicKey']]);
    $driver = Driver::factory()->complete(DriverStatus::Approved)->create();
    $this->actingAs($driver->user);
    $page = driverAt('');
    // A phone without Google's services: allowed, and then nobody to subscribe with.
    $page->script(<<<'JS'
        (() => {
            Object.defineProperty(Notification, 'permission', { get: () => window.answer ?? 'default' });
            Notification.requestPermission = async () => (window.answer = 'granted');
            PushManager.prototype.getSubscription = async () => null;
            PushManager.prototype.subscribe = async () => { throw new DOMException('push service not available', 'AbortError'); };
            document.querySelector('[x-data^=driverApp]')._x_dataStack[0].offerPush();
        })()
        JS);
    $page->wait(0.3)->click('[data-view="home"] [data-push-yes]')->wait(0.8)->assertVisible('[data-view="home"] [data-push="none"]')->assertSee(__('news.push.none', locale: 'ar'));
    driverScreen($page, 'driver-push-none-ar-mobile');
});

it('shows staff the trucks on a map and the late ones in a list', function (string $locale) {
    Queue::fake();
    $silent = roadOf(ShipmentStatus::InTransit);
    $this->travel(-30)->hours();
    Journal::moved($silent, ShipmentStatus::AtBorder, asDriver($silent->driver));
    app(RecordPosition::class)($silent, new Position(33.42, 41.10, 30), asDriver($silent->driver));
    $this->travelBack();
    $fine = roadOf(ShipmentStatus::AtBorder, name: 'سائق تجريبي ثان المثال');
    Journal::moved($fine, ShipmentStatus::AtLoading, asDriver($fine->driver));
    app(RecordPosition::class)($fine, new Position(32.60, 39.30, 30), asDriver($fine->driver));
    roadOf(ShipmentStatus::Assigned, name: 'سائق تجريبي ثالث المثال');

    $staff = staff('admin');
    $staff->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP', 'name' => 'Sarh Admin'])->save();
    $this->actingAs($staff);
    visit(route('filament.admin.language', $locale))->assertScript('document.documentElement.lang', $locale);
    $page = visit(TruckMap::getUrl())->resize(1440, 900)->wait(2)->assertPresent('.leaflet-container')->assertVisible("[data-truck='{$silent->tracking_no}'][data-late]")->assertVisible("[data-truck='{$fine->tracking_no}']:not([data-late])")
        ->assertPresent("[data-pin='{$silent->tracking_no}'][data-late]")->assertPresent("[data-pin='{$fine->tracking_no}']")->assertNoJavaScriptErrors();
    $page->screenshot(true, "admin-truck-map-{$locale}-desktop");
    $page->resize(390, 844)->wait(1)->assertScript('document.documentElement.scrollWidth <= innerWidth', true)->screenshot(true, "admin-truck-map-{$locale}-mobile");

    $page = visit(ShipmentResource::getUrl('index').'?tab=late')->resize(1440, 900)->wait(1.5)->assertSee($silent->tracking_no)->assertDontSee($fine->tracking_no)->assertNoJavaScriptErrors();
    $page->screenshot(true, "admin-late-{$locale}-desktop");
})->with(['ar', 'en']);
