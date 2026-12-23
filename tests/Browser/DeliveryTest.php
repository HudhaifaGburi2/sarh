<?php

/*
 * The end of a trip: the customer's receipt, the driver's pay, and both on the office's screen.
 * Screenshots for docs/screenshots/step-14 land in tests/Browser/Screenshots. Every name and
 * number here is invented.
 */

use App\Enums\DriverStatus;
use App\Enums\PaymentMethod;
use App\Enums\ShipmentPaperKind;
use App\Enums\ShipmentStatus;
use App\Filament\Resources\DriverPayments\DriverPaymentResource;
use App\Filament\Resources\Shipments\ShipmentResource;
use App\Models\Driver;
use App\Models\Product;
use App\Models\Shipment;
use App\Models\ShipmentLocation;
use App\Models\Site;
use App\Shipments\ConfirmDelivery;
use App\Shipments\Papers\SendPaper;
use App\Shipments\Pay\PayDriver;
use App\Shipments\Pay\VoidPayment;
use App\Support\Origin;

const RECEIPT_PHOTO = 'images/source/placeholder-horizon.jpg';

beforeEach(function (): void {
    config(['sarh.features.driver_app' => true]);
    demoCatalogue();
    fakePaperReader();
});

/** @param array<string, mixed> $with */
function endingTrip(ShipmentStatus $status, ?Driver $driver = null, array $with = []): Shipment
{
    $driver ??= Driver::factory()->complete(DriverStatus::Approved)->create(['full_name' => 'سائق تجريبي أول المثال']);
    $trip = Shipment::factory()->driven(ShipmentStatus::AtLoading, $driver)->create([
        'loading_site_id' => Site::factory()->create(['name' => 'معمل بيجي التجريبي', 'city' => 'بيجي'])->id,
        'product_id' => Product::query()->where('slug', '60-70')->value('id'), 'driver_fee' => 1250, ...$with,
    ]);
    giveCertificate($trip);
    $trip->refresh()->update(['status' => $status, 'delivered_at' => in_array($status, [ShipmentStatus::Delivered, ShipmentStatus::Closed], true) ? $trip->assigned_at->addDays(4) : null]);

    return $trip->refresh()->load('driver.user');
}

it('ends a trip with a photo of the receipt and goes on to the pay', function (string $locale) {
    $before = endingTrip(ShipmentStatus::Closed, with: ['assigned_at' => now()->subDays(20)]);
    app(PayDriver::class)($before, '1250', PaymentMethod::Transfer, now()->subDays(12), Origin::staff(staff('admin')));
    $driver = $before->driver;
    $trip = endingTrip(ShipmentStatus::InTransit, $driver);
    $this->actingAs($driver->user);

    // The browser's own location, so that the site's headers have a say too.
    $page = driverAt('trip', $locale, visit(driverPath($locale))->geolocation(31.95, 35.93)->resize(390, 844))->assertMissing('[data-receipt]');
    $whenOpened = ShipmentLocation::query()->count();
    $page->click('[data-step]')->wait(1.5)->assertPresent('[data-status="arrived"]')->assertPresent('[data-receipt]')->assertMissing('[data-step]');
    expect($whenOpened)->toBeGreaterThan(0)->and(ShipmentLocation::query()->count())->toBe($whenOpened + 1)->and(ShipmentLocation::query()->first()->only('latitude', 'longitude'))->toBe(['latitude' => '31.950000', 'longitude' => '35.930000']);
    driverScreen($page, "driver-receipt-{$locale}-mobile");

    $page->attach('[data-take-receipt]', resource_path(RECEIPT_PHOTO))->wait(2.5)->assertPresent('[data-view="pay"]')->assertVisible('[data-thanks]')
        ->assertPresent("[data-past='{$trip->tracking_no}'][data-pay='due'] [data-receipt='sent']")->assertPresent("[data-past='{$before->tracking_no}'][data-pay='paid'] [data-payment]");
    expect($trip->refresh()->status)->toBe(ShipmentStatus::Delivered)->and(ShipmentLocation::query()->count())->toBe($whenOpened + 2);
    driverScreen($page, "driver-pay-{$locale}-mobile");
    $page->click('[data-tab="trip"]')->wait(0.5)->assertPresent('[data-no-trip]')->click('[data-tab="pay"]')->wait(1)->assertMissing('[data-thanks]');

    // The first photo was not good.
    $page->attach("[data-past='{$trip->tracking_no}'] [data-take-receipt]", resource_path(RECEIPT_PHOTO))->wait(2)->assertPresent('[data-receipt="sent"]');
    expect($trip->papers()->where('kind', ShipmentPaperKind::Receipt)->count())->toBe(2);
    $page->resize(1440, 900)->wait(0.3);
    driverScreen($page, "driver-pay-{$locale}-desktop");
})->with(['ar', 'en']);

it('lets a driver without a receipt end the trip after a second question', function () {
    $trip = endingTrip(ShipmentStatus::Arrived);
    $this->actingAs($trip->driver->user);
    $page = driverAt('trip')->click('[data-no-receipt]')->wait(0.3)->assertVisible('[data-receipt] [data-sure]');
    driverScreen($page, 'driver-no-receipt-ar-mobile');
    $page->click('[data-receipt] [data-yes]')->wait(2)->assertPresent('[data-view="pay"]')->assertPresent('[data-receipt="wanted"]')->assertNoJavaScriptErrors();
    expect($trip->refresh()->status)->toBe(ShipmentStatus::Delivered);
});

it('opens on the pay from cold, also with nothing in it', function () {
    $driver = Driver::factory()->complete(DriverStatus::Approved)->create();
    $this->actingAs($driver->user);
    driverScreen(driverAt('pay')->assertVisible('[data-no-history]'), 'driver-pay-empty-ar-mobile');
});

it('shows the office the delivery, the pay and every payment', function (string $locale) {
    $admin = staff('admin');
    $admin->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP', 'name' => 'Sarh Admin'])->save();
    $by = Origin::staff($admin);
    $trip = endingTrip(ShipmentStatus::Arrived);
    app(SendPaper::class)($trip, ShipmentPaperKind::Receipt, resource_path(RECEIPT_PHOTO), asDriver($trip->driver));
    app(ConfirmDelivery::class)($trip, $by, 33700, true, $locale === 'ar' ? 'تأخر التفريغ يوماً' : 'Unloading took a day longer');
    app(VoidPayment::class)(app(PayDriver::class)($trip, '500', PaymentMethod::Cash, now(), $by), $by, $locale === 'ar' ? 'سُجلت لشحنة أخرى' : 'Written for another shipment');
    app(PayDriver::class)($trip, '400', PaymentMethod::Transfer, now(), $by, 'TR-1001');
    $waiting = endingTrip(ShipmentStatus::Arrived);
    app(SendPaper::class)($waiting, ShipmentPaperKind::Receipt, resource_path(RECEIPT_PHOTO), asDriver($waiting->driver));

    $this->actingAs($admin);
    visit(route('filament.admin.language', $locale))->assertScript('document.documentElement.lang', $locale);
    $page = visit(ShipmentResource::getUrl('view', ['record' => $trip]))->resize(1440, 900)->wait(1)
        ->assertPresent('[data-delivery="confirmed"] [data-row="shortage"][data-bad]')->assertPresent('[data-pay="part"]')->assertPresent('[data-payment="void"]')->assertPresent('[data-receipt]')
        ->assertNoJavaScriptErrors();
    $page->screenshot(true, "admin-delivery-{$locale}-desktop");
    $page->navigate(ShipmentResource::getUrl('index').'?tab=to_confirm')->wait(1)->assertSee($waiting->tracking_no)->assertDontSee($trip->tracking_no)->assertNoJavaScriptErrors()
        ->screenshot(true, "admin-shipments-{$locale}-desktop");
    $page->navigate(DriverPaymentResource::getUrl())->wait(1)->assertSee('TR-1001')->assertNoJavaScriptErrors()->screenshot(true, "admin-payments-{$locale}-desktop");
    $page->resize(390, 844)->wait(0.5)->screenshot(true, "admin-payments-{$locale}-mobile");
    $page->navigate(ShipmentResource::getUrl('view', ['record' => $trip]))->wait(1)->screenshot(true, "admin-delivery-{$locale}-mobile");
})->with(['ar', 'en']);
