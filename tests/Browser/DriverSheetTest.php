<?php

/*
 * The drivers' Excel file for the factory, made by staff or downloaded by the factory on its own page.
 * Screenshots for docs/screenshots/step-34 land in tests/Browser/Screenshots.
 * Every name and number here is invented.
 */

use App\Enums\DriverStatus;
use App\Enums\OrganizationType;
use App\Enums\ShipmentStatus;
use App\Filament\Resources\Orders\OrderResource;
use App\Models\Driver;
use App\Models\Order;
use App\Models\Organization;
use App\Models\Product;
use App\Models\Shipment;
use App\Models\Site;

it('lets staff check the drivers of an order and make the file for the factory', function (string $locale) {
    demoCatalogue();
    $product = Product::query()->where('slug', '60-70')->firstOrFail();
    $order = Order::factory()->create(['product_id' => $product->id, 'merchant_id' => Organization::factory()->create(['name' => 'شركة طرق تجريبية'])->id]);

    foreach (['سائق تجريبي أول المثال' => ShipmentStatus::Assigned, 'سائق تجريبي ثانٍ المثال' => ShipmentStatus::AtLoading, 'سائق تجريبي ثالث المثال' => ShipmentStatus::InTransit] as $name => $status) {
        $driver = Driver::factory()->complete(DriverStatus::Approved)->create(['full_name' => $name]);
        Shipment::factory()->driven($status, $driver)->create(['order_id' => $order->id, 'product_id' => $product->id]);
    }

    $staff = staff('admin');
    $staff->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP', 'name' => 'Sarh Admin'])->save();
    $this->actingAs($staff);
    visit(route('filament.admin.language', $locale))->assertScript('document.documentElement.lang', $locale);

    $page = visit(OrderResource::getUrl('view', ['record' => $order]))->resize(1440, 1400)->wait(1);
    $page->script('[...document.querySelectorAll("button")].find((button) => (button.getAttribute("wire:click") ?? "").includes("driver_sheet")).click()');
    $page->wait(1.5)->assertCount('.fi-modal-window [type="checkbox"][value]:checked', 2 + 26)
        ->assertNoJavaScriptErrors()->screenshot(false, "driver-sheet-{$locale}-desktop")
        ->resize(390, 844)->wait(0.5)->screenshot(false, "driver-sheet-{$locale}-mobile");
})->with(['ar', 'en']);

it('shows a factory its orders with the company and the drivers', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);
    openPhoneLogin();
    demoCatalogue();
    $factory = Organization::factory()->create(['type' => OrganizationType::Manufacturer, 'name' => 'شركة المصافي التجريبية']);
    $site = Site::factory()->create(['organization_id' => $factory->id, 'name' => 'معمل بيجي التجريبي', 'city' => 'بيجي']);
    $product = Product::query()->where('slug', '60-70')->firstOrFail();

    foreach (['شركة طرق تجريبية' => ['سائق تجريبي أول المثال', 'سائق تجريبي ثانٍ المثال', 'سائق تجريبي ثالث المثال'], 'شركة تاجر تجريبي للتجارة العامة' => ['سائق تجريبي رابع المثال', 'سائق تجريبي خامس المثال']] as $company => $names) {
        $order = Order::factory()->create(['product_id' => $product->id, 'merchant_id' => Organization::factory()->create(['name' => $company])->id]);

        foreach ($names as $i => $name) {
            Shipment::factory()->driven($i === 0 ? ShipmentStatus::AtLoading : ShipmentStatus::Assigned, Driver::factory()->complete(DriverStatus::Approved)->create(['full_name' => $name]))
                ->create(['order_id' => $order->id, 'product_id' => $product->id, 'loading_site_id' => $site->id]);
        }
    }

    asPartner($factory);
    $page = visit("/{$locale}/account/{$factory->code}/groups")->resize(390, 844)->wait(0.8)->assertCount('[data-group]', 2)->assertCount('[data-coming]', 5);
    partnerScreen($page, "factory-groups-{$locale}");
    $page->click('[data-group]:first-child [data-download]')->wait(1.5)->assertNoJavaScriptErrors();
})->with(['ar', 'en']);
