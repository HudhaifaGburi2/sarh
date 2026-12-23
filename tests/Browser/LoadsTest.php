<?php

/*
 * Loads and trips as the driver sees them, and the pages staff run them from. Screenshots for
 * docs/screenshots/step-11 land in tests/Browser/Screenshots. Every name here is invented.
 */

use App\Enums\OrderStatus;
use App\Enums\PlaceStatus;
use App\Enums\ShipmentStatus;
use App\Enums\SiteType;
use App\Enums\Source;
use App\Filament\Pages\ManageLogisticsSettings;
use App\Filament\Resources\Loads\LoadResource;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Shipments\ShipmentResource;
use App\Loads\AcceptLoad;
use App\Loads\JoinWaitingList;
use App\Loads\LeaveLoad;
use App\Models\Load;
use App\Models\Order;
use App\Models\Organization;
use App\Models\Product;
use App\Models\Shipment;
use App\Models\Site;
use App\PhoneLogin\OtpChannel;
use App\Shipments\MoveShipment;
use App\Support\Origin;
use Tests\Support\ArrayOtpChannel;

beforeEach(function () {
    config(['sarh.features.driver_app' => true, 'sarh.features.client_portal' => true]);
});

/** An open announcement with places a person can read. */
function announce(int $trucks, array $with = []): Load
{
    static $places = [];
    $places = array_filter($places, fn (Site $site): bool => Site::query()->whereKey($site->id)->exists());
    $places['from'] ??= Site::factory()->create([
        'name' => 'معمل بيجي التجريبي', 'city' => 'بيجي', 'contact_name' => 'أبو تجربة', 'contact_phone_e164' => '+9647700000009', 'latitude' => 34.93, 'longitude' => 43.49,
    ]);
    $places['to'] ??= Site::factory()->create(['type' => SiteType::Customer, 'name' => 'مستودع عمّان التجريبي', 'city' => 'عمّان', 'country_iso3' => 'JOR', 'contact_phone_e164' => '+962790000009']);

    return Load::factory()->open($trucks)->create([
        'product_id' => Product::query()->where('slug', '60-70')->value('id') ?? Product::query()->value('id'),
        'loading_site_id' => $places['from']->id, 'destination_site_id' => $places['to']->id, ...$with,
    ]);
}

/** Opens the app at a place in it, from cold. The browser plugin drops the part after #, so the page sets it. */
function driverAt(string $hash, string $locale = 'ar', mixed $page = null): mixed
{
    $page ??= visit(driverPath($locale))->resize(390, 844);
    $page->script("location.hash = '{$hash}'; location.reload()");

    return $page->wait(2);
}

it('takes a driver from the announcement to the customer', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);
    demoCatalogue();
    $load = announce(3, ['note' => $locale === 'ar' ? 'صهريج مُدفّأ' : 'Heated tank']);
    $full = announce(1, ['driver_fee' => 1100]);
    $other = driverFor($full);
    app(AcceptLoad::class)($full, $other, asDriver($other));
    $driver = driverFor($load);
    $driver->update(['is_available' => false]);
    $this->actingAs($driver->user);

    // The link from the drivers' group opens the load itself.
    $page = driverAt("load-{$load->id}", $locale)
        ->assertPresent('[data-view="load"]')->assertSeeIn('[data-number]', (string) $load->id)
        ->assertPresent('[data-refusal="not_available"]');
    driverScreen($page, "driver-load-not-available-{$locale}-mobile");
    $page->click('[data-available-now]')->wait(1.2)->assertMissing('[data-refusal]')->assertVisible('[data-take]');
    driverScreen($page, "driver-load-{$locale}-mobile");

    $page->click('[data-back]')->wait(0.6)->assertPresent("[data-load=\"{$load->id}\"] [data-chip=\"free\"]")
        ->assertPresent("[data-load=\"{$full->id}\"] [data-chip=\"full\"]");
    driverScreen($page, "driver-loads-{$locale}-mobile");

    // Full: waits, a place comes free, and it is offered with a time to answer.
    $page->click("[data-load=\"{$full->id}\"]")->wait(1)->click('[data-wait]')->wait(1)->assertPresent('[data-waiting]');
    driverScreen($page, "driver-load-waiting-{$locale}-mobile");
    app(LeaveLoad::class)($other->places()->sole(), asDriver($other));
    driverAt("load-{$full->id}", $locale, $page)->assertPresent('[data-offer]');
    driverScreen($page, "driver-load-offered-{$locale}-mobile");
    $page->click('[data-decline]')->wait(1.2)->assertMissing('[data-offer]')->assertPresent('[data-take]');

    // Takes the first one, after saying yes.
    $page->click('[data-back]')->wait(0.6)->click("[data-load=\"{$load->id}\"]")->wait(1)
        ->click('[data-view="load"] [data-take]')->wait(0.4)->assertVisible('[data-sure]');
    driverScreen($page, "driver-load-sure-{$locale}-mobile");
    $page->click('[data-yes]')->wait(1.5)->assertPresent('[data-view="trip"][data-status="assigned"]')->assertSeeIn('[data-site="from"]', 'أبو تجربة');
    driverScreen($page, "driver-trip-{$locale}-mobile");
    $shipment = Shipment::query()->whereBelongsTo($driver)->sole();
    expect($shipment->load_id)->toBe($load->id);

    // One button at a time, to the customer.
    $page->click('[data-step]')->wait(1.2)->assertPresent('[data-status="at_loading"]')->assertVisible('[data-wait-loading]')->assertMissing('[data-step]');
    app(MoveShipment::class)($shipment->refresh(), ShipmentStatus::Loaded, new Origin(staff(), Source::Admin));
    driverAt('trip', $locale, $page)->assertPresent('[data-status="loaded"]')
        ->click('[data-step]')->wait(1.2)->assertPresent('[data-status="at_border"]')
        ->click('[data-step]')->wait(1.2)->assertPresent('[data-status="in_transit"]');
    driverScreen($page, "driver-trip-moving-{$locale}-mobile");
    $page->click('[data-tab="home"]')->wait(0.6)->assertVisible('[data-current-trip]');
    driverScreen($page, "driver-home-on-trip-{$locale}-mobile");
    $page->click('[data-current-trip]')->wait(0.6)->click('[data-step]')->wait(1.2)->assertPresent('[data-status="arrived"]');
    $page->resize(1440, 900)->wait(0.3);
    driverScreen($page, "driver-trip-{$locale}-desktop");

    expect($shipment->refresh()->status)->toBe(ShipmentStatus::Arrived)->and($shipment->events()->count())->toBeGreaterThanOrEqual(5);
})->with(['ar', 'en']);

it('keeps the trip for reading without internet, and gives it back when the driver cannot go', function () {
    demoCatalogue();
    $load = announce(1);
    $driver = driverFor($load);
    $this->actingAs($driver->user);
    app(AcceptLoad::class)($load, $driver, asDriver($driver));

    $page = driverAt('trip')->assertPresent('[data-view="trip"][data-status="assigned"]');
    $page->script('navigator.serviceWorker.ready.then(() => { const real = window.fetch; window.fetch = () => Promise.reject(new TypeError("offline")); window.back = () => { window.fetch = real; }; })');

    // The answer is lost: nothing changes on the screen, and pressing again later works.
    $page->click('[data-step]')->wait(0.8)->assertPresent('[data-status="assigned"]')->assertSee(__('driver.offline_action', locale: 'ar'));
    $page->assertScript('JSON.parse(localStorage.getItem("sarh.driver.trip")).from.phone.length > 5', true)->script('window.back()');

    $page->click('[data-leave]')->wait(0.3)->assertVisible('[data-sure]');
    driverScreen($page, 'driver-trip-leave-ar-mobile');
    $page->click('[data-sure] [data-yes]')->wait(1.5)->assertPresent('[data-view="home"]')->assertMissing('[data-current-trip]')
        ->assertScript('localStorage.getItem("sarh.driver.trip")', null);
    expect($load->places()->sole()->status)->toBe(PlaceStatus::Left)->and($load->refresh()->trucks_taken)->toBe(0);

    $page->click('[data-tab="trip"]')->wait(0.5)->assertVisible('[data-no-trip]');
    driverScreen($page, 'driver-trip-none-ar-mobile');
});

it('opens a shared load after signing in', function () {
    demoCatalogue();
    app()->instance(OtpChannel::class, new ArrayOtpChannel);
    $load = announce(2);
    $driver = driverFor($load);

    $page = driverAt("load-{$load->id}")
        ->fill('#d-phone', $driver->user->phone_e164)->click('[data-send]')->wait(1)
        ->fill('#d-code', end(ArrayOtpChannel::$codes))->click('[data-verify]')->wait(2)
        ->assertPresent('[data-view="load"]')->assertSeeIn('[data-number]', (string) $load->id)->assertVisible('[data-take]')->assertNoJavaScriptErrors();
    driverAt('load-999', 'ar', $page)->assertPresent('[data-view="home"]')->assertSee(__('driver.load.gone', locale: 'ar'));
});

it('runs the loads in the admin', function (string $locale) {
    demoCatalogue();
    $admin = staff('admin');
    $admin->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP', 'name' => 'Sarh Admin'])->save();
    $merchant = Organization::factory()->create(['name' => $locale === 'ar' ? 'شركة طرق تجريبية' : 'Example Roads Co.']);
    $load = announce(3);
    $order = Order::factory()->create(['merchant_id' => $merchant->id, 'product_id' => $load->product_id, 'destination_site_id' => $load->destination_site_id, 'status' => OrderStatus::InProgress]);
    $load->update(['order_id' => $order->id]);
    foreach (range(1, 5) as $i) {
        $driver = driverFor($load, ['full_name' => $locale === 'ar' ? "سائق تجريبي {$i}" : "Example Driver {$i}"]);
        $driver->user->update(['name' => $driver->full_name]);
        $i <= 3 ? app(AcceptLoad::class)($load->refresh(), $driver, asDriver($driver)) : app(JoinWaitingList::class)($load->refresh(), $driver, asDriver($driver));
    }
    announce(4, ['driver_fee' => 1000]);
    $shipment = $load->shipments()->first();
    $move = app(MoveShipment::class);
    $move($shipment, ShipmentStatus::AtLoading, asDriver($shipment->driver));
    $move($shipment->refresh(), ShipmentStatus::Loaded, new Origin($admin, Source::Admin));

    $this->actingAs($admin);
    visit(route('filament.admin.language', $locale))->assertScript('document.documentElement.lang', $locale);
    $page = visit(LoadResource::getUrl())->resize(1440, 900)->wait(1)->assertNoJavaScriptErrors();
    $page->screenshot(false, "admin-loads-{$locale}-desktop");
    foreach ([
        'load' => LoadResource::getUrl('view', ['record' => $load]),
        'load-new' => LoadResource::getUrl('create'),
        'order' => OrderResource::getUrl('view', ['record' => $order]),
        'shipments' => ShipmentResource::getUrl(),
        'shipment' => ShipmentResource::getUrl('view', ['record' => $shipment]),
        'logistics-settings' => ManageLogisticsSettings::getUrl(),
    ] as $name => $url) {
        $page->navigate($url)->wait(1)->assertNoJavaScriptErrors()->screenshot(true, "admin-{$name}-{$locale}-desktop");
    }
    $page->navigate(LoadResource::getUrl('view', ['record' => $load]))->resize(390, 844)->wait(1)->screenshot(true, "admin-load-{$locale}-mobile");
    $page->navigate(ShipmentResource::getUrl('view', ['record' => $shipment]))->wait(1)->screenshot(true, "admin-shipment-{$locale}-mobile");
})->with(['ar', 'en']);
