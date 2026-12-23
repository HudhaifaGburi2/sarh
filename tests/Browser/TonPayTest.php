<?php

/*
 * Pay by the ton (ADR 0020). Screenshots for docs/screenshots/step-23 land in
 * tests/Browser/Screenshots. Every name and number here is invented.
 */

use App\Enums\DriverStatus;
use App\Enums\PaymentMethod;
use App\Enums\ShipmentStatus;
use App\Filament\Resources\FactoryAccounts\FactoryAccountResource;
use App\Filament\Resources\Loads\LoadResource;
use App\Filament\Resources\Shipments\ShipmentResource;
use App\Models\Driver;
use App\Models\Shipment;
use App\Models\Site;
use App\Shipments\Pay\FactoryPrice;
use App\Shipments\Pay\PayFactory;
use App\Support\Origin;
use App\WeighSlips\RecordWeighSlip;
use App\WeighSlips\SlipFacts;

it('shows the office the price of a ton and the factory account', function (string $locale) {
    demoCatalogue();
    $admin = staff('admin');
    $admin->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP', 'name' => 'Sarh Admin'])->save();
    $by = Origin::staff($admin);
    $site = Site::factory()->create(['name' => $locale === 'ar' ? 'معمل بيجي التجريبي' : 'Example Refinery, Baiji']);
    foreach ([25100, 33950] as $kg) {
        $driver = Driver::factory()->complete(DriverStatus::Approved)->create(['full_name' => $locale === 'ar' ? 'سائق تجريبي أول المثال' : 'Example Driver']);
        $trip = Shipment::factory()->driven(ShipmentStatus::AtLoading, $driver)->create(['loading_site_id' => $site->id, 'planned_kg' => 34000, 'driver_rate' => 30, 'driver_fee' => 1020, 'factory_rate' => 320]);
        app(FactoryPrice::class)($trip, '320', 850, $by);
        giveCertificate($trip, ['netKg' => $kg]);
        app(RecordWeighSlip::class)->confirm($trip->refresh(), new SlipFacts(netKg: $kg), $by);
    }
    app(PayFactory::class)($site, '15000', PaymentMethod::Transfer, now(), $by, 'TR-100');

    $this->actingAs($admin);
    visit(route('filament.admin.language', $locale))->assertScript('document.documentElement.lang', $locale);
    $page = visit(FactoryAccountResource::getUrl())->resize(1440, 900)->wait(1)->assertNoJavaScriptErrors();
    $page->screenshot(true, "admin-factory-accounts-{$locale}-desktop");
    foreach (['factory-account' => FactoryAccountResource::getUrl('view', ['record' => $site]), 'pay-by-ton' => ShipmentResource::getUrl('view', ['record' => $trip])] as $name => $url) {
        $page->navigate($url)->resize(1440, 900)->wait(1)->assertNoJavaScriptErrors()->screenshot(true, "admin-{$name}-{$locale}-desktop");
        $page->resize(390, 844)->wait(0.5)->screenshot(true, "admin-{$name}-{$locale}-mobile");
    }

    // One amount for the trip, or a price for each ton: one field at a time.
    $page->navigate(LoadResource::getUrl('create'))->resize(1440, 900)->wait(1)->assertPresent('[id$="driver_rate"]')->assertMissing('[id$="driver_fee"]')->screenshot(true, "admin-load-by-ton-{$locale}-desktop");
    $page->select('[id$="pay_by"]', 'trip')->wait(1.5)->assertPresent('[id$="driver_fee"]')->assertMissing('[id$="driver_rate"]')->assertNoJavaScriptErrors();
})->with(['ar', 'en']);

it('shows the driver the price of a ton, then the amount', function (string $locale) {
    config(['sarh.features.driver_app' => true]);
    demoCatalogue();
    $trip = Shipment::factory()->driven(ShipmentStatus::AtLoading)->create(['planned_kg' => 34000, 'driver_rate' => 30, 'driver_fee' => 1020]);
    $this->actingAs($trip->driver->user);
    $page = driverAt('trip', $locale)->assertSee('1,020');
    driverScreen($page, "driver-by-ton-{$locale}-mobile");
    app(RecordWeighSlip::class)->confirm($trip, new SlipFacts(netKg: 33950), Origin::staff(staff('admin')));
    driverAt('trip', $locale, $page)->assertSee('1,018.50');
    driverScreen($page, "driver-by-ton-weighed-{$locale}-mobile");
})->with(['ar', 'en']);
