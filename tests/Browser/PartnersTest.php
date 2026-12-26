<?php

/*
 * The company accounts on the website: a merchant follows trucks, a cargo company takes loads,
 * a manufacturer writes certificates. Screenshots for docs/screenshots/step-17 land in
 * tests/Browser/Screenshots. Every name and number here is invented.
 */

use App\Enums\DriverStatus;
use App\Enums\OrganizationType;
use App\Enums\PaymentMethod;
use App\Enums\ShipmentStatus;
use App\Filament\Resources\Organizations\OrganizationResource;
use App\Models\Driver;
use App\Models\Load;
use App\Models\Order;
use App\Models\Organization;
use App\Models\Product;
use App\Models\Shipment;
use App\Models\Site;
use App\Models\User;
use App\Shipments\MoveShipment;
use App\Shipments\Pay\PayDriver;
use App\Support\Origin;

/** The site in one language, with a plant of a manufacturer to load at. */
function openAccounts(?string $locale = null): void
{
    $locale === null || test()->refreshApplicationWithLocale($locale);
    openPhoneLogin();
    demoCatalogue();
    fakePaperReader();
    test()->product = Product::query()->where('slug', '60-70')->firstOrFail();
    test()->plant = Site::factory()->create(['name' => 'معمل بيجي التجريبي', 'city' => 'بيجي', 'organization_id' => Organization::factory()->create(['type' => OrganizationType::Manufacturer, 'name' => 'شركة المصافي التجريبية'])->id]);
}

function partnerDriver(string $name, array $with = []): Driver
{
    return Driver::factory()->complete(DriverStatus::Approved)->create(['full_name' => $name, 'is_available' => true, ...$with]);
}

it('lets a merchant follow the trucks and confirm what arrived', function (string $locale) {
    openAccounts($locale);
    $merchant = Organization::factory()->create(['name' => $locale === 'ar' ? 'شركة طرق تجريبية' : 'Example Roads Co.']);
    $site = Site::factory()->create(['organization_id' => $merchant->id, 'name' => 'مستودع تجريبي', 'city' => 'عمّان']);
    $order = Order::factory()->create(['merchant_id' => $merchant->id, 'product_id' => $this->product->id, 'destination_site_id' => $site->id, 'quantity_kg' => 170000]);
    $staff = Origin::staff(staff());
    $truck = function (ShipmentStatus $status, array $with = []) use ($order, $site, $staff): Shipment {
        $trip = Shipment::factory()->driven(ShipmentStatus::AtLoading, partnerDriver('سائق تجريبي'))->create([
            'order_id' => $order->id, 'product_id' => $order->product_id, 'loading_site_id' => $this->plant->id, 'destination_site_id' => $site->id, 'driver_fee' => 1250, 'planned_kg' => 34000,
        ]);
        giveCertificate($trip, ['number' => "B-{$trip->id}", 'netKg' => 34000, 'seals' => ["44{$trip->id}1", "44{$trip->id}2"]]);
        if ($status !== ShipmentStatus::Loaded) {
            app(MoveShipment::class)($trip->refresh(), $status, $staff);
        }
        $trip->refresh()->update($with);

        return $trip;
    };
    $truck(ShipmentStatus::Arrived, ['status' => ShipmentStatus::Delivered, 'received_kg' => 33920, 'seals_intact' => true, 'delivery_confirmed_at' => now()]);
    $arrived = $truck(ShipmentStatus::Arrived);
    $truck(ShipmentStatus::Departed, ['expected_on' => now()->addDays(2)]);
    asPartner($merchant);

    $page = visit("/{$locale}/account/{$merchant->code}/orders")->wait(0.8);
    $page->assertPresent('[data-order]')->assertCount('[data-trucks="on_way"] [data-truck]', 2);
    partnerScreen($page, "account-orders-{$locale}");

    $page->resize(390, 844)->click("[data-truck=\"{$arrived->tracking_no}\"]")->wait(1)->assertPresent('[data-confirm]');
    partnerScreen($page, "account-truck-{$locale}");
    $page->resize(390, 844)->click('[data-confirm] button[type="submit"]')->wait(1)->assertVisible('#f-received-error');
    $page->fill('#f-received', '33.9')->click('label:has(input[name="seals"][value="1"])')->click('[data-confirm] button[type="submit"]')->wait(1.2)
        ->assertPresent('[data-confirmed]')->assertMissing('[data-confirm]');
    partnerScreen($page, "account-truck-done-{$locale}");
    expect($arrived->refresh()->only('received_kg', 'seals_intact'))->toBe(['received_kg' => 33900, 'seals_intact' => true]);
})->with(['ar', 'en']);

it('lets a cargo company take a place for its driver and see what it is owed', function (string $locale) {
    openAccounts($locale);
    $company = Organization::factory()->carrier()->create(['name' => $locale === 'ar' ? 'شركة نقل تجريبية' : 'Example Carriers Co.']);
    $site = Site::factory()->create(['name' => 'مستودع تجريبي', 'city' => 'عمّان']);
    [$first, $second, $third] = array_map(fn (string $name): Driver => partnerDriver($name, ['organization_id' => $company->id]), ['سائق تجريبي أول', 'سائق تجريبي ثان', 'سائق تجريبي ثالث']);
    $first->products()->attach($this->product);
    $second->products()->attach($this->product);
    $third->update(['licence_expires_on' => now()->subDays(3)]);
    $with = ['product_id' => $this->product->id, 'loading_site_id' => $this->plant->id, 'destination_site_id' => $site->id];
    $load = Load::factory()->open(3)->create([...$with, 'loading_from' => now()->addDays(3), 'loading_to' => now()->addDays(4)]);
    $paid = Shipment::factory()->driven(ShipmentStatus::Delivered, $second)->create([...$with, 'driver_fee' => 1250, 'delivered_at' => now()->subDays(2)]);
    app(PayDriver::class)($paid, '500', PaymentMethod::cases()[0], now(), Origin::staff(staff()));
    asPartner($company);

    $page = visit("/{$locale}/account/{$company->code}/loads")->resize(390, 844)->wait(0.8)->assertPresent("[data-load=\"{$load->id}\"]");
    $page->click('[data-pick]')->wait(0.8);
    partnerScreen($page, "account-loads-{$locale}");
    $page->resize(390, 844)->click("input[name=\"driver\"][value=\"{$first->id}\"]")->click('[data-choose] button[type="submit"]')->wait(1.2)->assertPresent('[data-place="taken"]');
    partnerScreen($page, "account-loads-taken-{$locale}");
    expect($first->liveTrip()?->carrier_id)->toBe($company->id);

    // It asks once before the place goes to someone else.
    $page->resize(390, 844)->click('[data-give-up]')->wait(0.4)->click('[data-give-up-yes]')->wait(1.2)->assertMissing('[data-place]');
    expect($first->liveTrip())->toBeNull();

    $page->click('[data-page="trips"]')->wait(1)->assertPresent('[data-due]')->assertPresent('[data-pay="part"]');
    partnerScreen($page, "account-trips-{$locale}");
    $page->resize(390, 844)->click('[data-page="drivers"]')->wait(1)->assertCount('[data-driver]', 3);
    partnerScreen($page, "account-drivers-{$locale}");
})->with(['ar', 'en']);

it('lets a manufacturer write certificates and send the sheet', function (string $locale) {
    openAccounts($locale);
    $company = $this->plant->organization;
    $merchant = Organization::factory()->create(['name' => 'شركة طرق تجريبية']);
    $trucks = array_map(fn (string $name): Shipment => Shipment::factory()->driven(ShipmentStatus::AtLoading, partnerDriver($name))->create([
        'loading_site_id' => $this->plant->id, 'product_id' => $this->product->id, 'order_id' => Order::factory()->create(['merchant_id' => $merchant->id, 'product_id' => $this->product->id])->id,
    ]), ['سائق تجريبي أول المثال', 'سائق تجريبي ثان المثال']);
    asPartner($company);

    $page = visit("/{$locale}/account/{$company->code}/trucks")->resize(390, 844)->wait(0.8)->assertCount('[data-truck]', 2);
    $page->click("[data-truck=\"{$trucks[0]->tracking_no}\"] [data-open]")->wait(0.8)->assertVisible('[data-write]');
    $page->click('[data-write] button[type="submit"]')->wait(1)->assertAttribute('[name="form.number"]', 'aria-invalid', 'true');
    partnerScreen($page, "account-trucks-{$locale}");
    $page->resize(390, 844)->fill('[name="form.number"]', '٤٥٦')->fill('[name="form.weight"]', '34.1')->fill('[name="form.seals"]', '7001 7002')
        ->click('[data-write] button[type="submit"]')->wait(1.2)->assertCount('[data-truck]', 1);
    expect($trucks[0]->certificate()->sole()->only('certificate_no', 'net_kg'))->toBe(['certificate_no' => '456', 'net_kg' => 34100]);

    $page->click('[data-page="certificates"]')->wait(1)->assertPresent('[data-certificate]');
    partnerScreen($page, "account-certificates-{$locale}");
})->with(['ar', 'en']);

it('goes back to the sign-in when the session has ended, instead of an error', function () {
    openAccounts('ar');
    $company = $this->plant->organization;
    $trip = Shipment::factory()->driven(ShipmentStatus::AtLoading, partnerDriver('سائق تجريبي'))->create(['loading_site_id' => $this->plant->id, 'product_id' => $this->product->id]);
    asPartner($company);
    $page = visit("/ar/account/{$company->code}/trucks")->resize(390, 844)->wait(0.8);
    auth()->guard('web')->logout();
    $page->click("[data-truck=\"{$trip->tracking_no}\"] [data-open]")->wait(1.5)->assertPathIs('/ar/account')->assertPresent('#f-phone');
});

it('shows staff who may open a company account', function (string $locale) {
    openAccounts();
    $company = $this->plant->organization;
    $person = User::factory()->create(['email' => null, 'password' => null, 'name' => $locale === 'ar' ? 'مسؤول تجريبي' : 'Example Manager', 'phone_e164' => '+9647700000021', 'last_login_at' => now()->subHours(5)]);
    $company->users()->attach($person);
    $admin = staff('admin');
    $admin->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP', 'name' => 'Sarh Admin'])->save();
    $this->actingAs($admin);
    visit(route('filament.admin.language', $locale))->assertScript('document.documentElement.lang', $locale);
    $page = visit(OrganizationResource::getUrl('view', ['record' => $company]))->resize(1440, 900)->wait(1)->assertSee($person->name)->assertNoJavaScriptErrors();
    $page->screenshot(true, "admin-company-{$locale}-desktop")->resize(390, 844)->wait(0.5)->screenshot(true, "admin-company-{$locale}-mobile");
})->with(['ar', 'en']);
