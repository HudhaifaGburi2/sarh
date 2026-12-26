<?php

/*
 * Customs clearance: the broker's account, the driver's trip at the border, and the office's
 * side. Screenshots for docs/screenshots/step-19 land in tests/Browser/Screenshots. Every name
 * and number is invented.
 */

use App\Customs\AddPaper;
use App\Customs\MoveClearance;
use App\Enums\ClearanceStatus;
use App\Enums\CustomsPaperKind;
use App\Enums\DriverDocument;
use App\Enums\DriverStatus;
use App\Enums\OrganizationType;
use App\Enums\ShipmentStatus;
use App\Enums\SiteType;
use App\Filament\Pages\ManageCustomsSettings;
use App\Filament\Resources\CustomsClearances\CustomsClearanceResource;
use App\Models\CustomsClearance;
use App\Models\Driver;
use App\Models\Order;
use App\Models\Organization;
use App\Models\Product;
use App\Models\Site;
use App\Shipments\MoveShipment;
use App\Support\Origin;
use Illuminate\Support\Facades\Storage;

/** The site in one language, with a broker, a border and a customer in another country. */
function openCustoms(?string $locale = null): void
{
    $locale === null || test()->refreshApplicationWithLocale($locale);
    openPhoneLogin();
    demoCatalogue();
    $test = test();
    $test->office = staff('admin');
    $test->office->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP', 'name' => 'Sarh Admin'])->save();
    $test->by = Origin::staff($test->office);
    $test->product = Product::query()->where('slug', '60-70')->firstOrFail();
    $test->product->update(['hs_code' => '2713.20']);
    $test->broker = broker(['name' => $locale === 'en' ? 'Example Customs Office' : 'مكتب التخليص التجريبي', 'contact_phone_e164' => '+9647700000077']);
    customsSettings(['broker_id' => $test->broker->id, 'usual_usd' => '350.00']);
    $merchant = Organization::factory()->create(['name' => 'شركة طرق تجريبية']);
    $test->order = Order::factory()->create([
        'merchant_id' => $merchant->id, 'product_id' => $test->product->id,
        'destination_site_id' => Site::factory()->create(['type' => SiteType::Customer, 'name' => 'مستودع تجريبي', 'city' => 'عمّان', 'country_iso3' => 'JOR'])->id,
    ]);
    $test->plant = Site::factory()->create(['name' => 'معمل بيجي التجريبي', 'city' => 'بيجي', 'organization_id' => Organization::factory()->create(['type' => OrganizationType::Manufacturer])->id]);
}

/** A loaded truck of the order with its customs file, and all papers but some of the driver's. */
function customsTruck(string $name, ShipmentStatus $status = ShipmentStatus::AtBorder): CustomsClearance
{
    $test = test();
    $driver = Driver::factory()->complete(DriverStatus::Approved)->create(['full_name' => $name, 'is_available' => true]);
    $trip = borderTrip(ShipmentStatus::AtLoading, ['order_id' => $test->order->id, 'product_id' => $test->product->id, 'loading_site_id' => $test->plant->id, 'destination_site_id' => $test->order->destination_site_id], $driver);
    giveCertificate($trip, ['number' => "B-{$trip->id}00", 'netKg' => 33810, 'seals' => ["66{$trip->id}1", "66{$trip->id}2"]]);
    driverPhoto($driver, DriverDocument::Passport);
    driverPhoto($driver, DriverDocument::VehicleRegistration);
    $clearance = customsFile($trip, $test->broker);
    $add = app(AddPaper::class);
    $add($clearance, CustomsPaperKind::Invoice, pdf(), $test->by, "INV-{$trip->id}");
    $add($clearance, CustomsPaperKind::PackingList, pdf(), $test->by);
    if ($test->order->customsPapers()->doesntExist()) {
        $add($clearance, CustomsPaperKind::Origin, pdf(), $test->by, 'CO-2026-7', true);
        $add($clearance, CustomsPaperKind::Contract, pdf(), $test->by, forOrder: true);
    }
    if ($status !== ShipmentStatus::Loaded) {
        app(MoveShipment::class)($trip->refresh(), $status, $test->by);
    }

    return $clearance->refresh();
}

it('lets a broker clear a truck from start to end', function (string $locale) {
    openCustoms($locale);
    $clearance = customsTruck('سائق تجريبي أول المثال');
    $coming = customsTruck('سائق تجريبي ثان المثال', ShipmentStatus::Loaded);
    app(MoveClearance::class)->submit($coming, $this->by, 'D-2041');
    app(MoveClearance::class)->clear(customsTruck('سائق تجريبي ثالث المثال'), $this->by, 'D-2040', '150.00');
    asPartner($this->broker);

    $page = visit("/{$locale}/account/{$this->broker->code}/clearances")->wait(0.8)->assertCount('[data-group="open"] [data-clearance]', 2)->assertCount('[data-group="done"] [data-clearance]', 1);
    partnerScreen($page, "customs-list-{$locale}");

    $page->resize(390, 844)->click("[data-clearance=\"{$clearance->id}\"] a")->wait(1)->assertPresent('[data-customs-status="collecting"]');
    $page->click('[data-step="submit"]')->wait(0.8)->click('[data-save]')->wait(1)->assertAttribute('#f-declarationNo', 'aria-invalid', 'true');
    partnerScreen($page, "customs-file-{$locale}");
    $page->resize(390, 844)->fill('#f-declarationNo', 'D-2042')->click('[data-save]')->wait(1.2)->assertPresent('[data-customs-status="submitted"]')->assertMissing('[data-form]');

    $page->click('[data-step="ask"]')->wait(0.8)->fill('#f-text', $locale === 'ar' ? 'يطلبون شهادة المنشأ الأصلية' : 'They ask for the original certificate of origin')->click('[data-save]')->wait(1.2)->assertPresent('[data-remark]');
    $page->click('[data-step="clear"]')->wait(0.8)->assertValue('#f-declarationNo', 'D-2042')->fill('#f-fee', '١٥٠');
    partnerScreen($page, "customs-clear-{$locale}");
    $page->resize(390, 844)->click('[data-save]')->wait(1.2)->assertPresent('[data-customs-status="cleared"]')->assertMissing('[data-steps]')->assertMissing('[data-item="passport"]');
    partnerScreen($page, "customs-cleared-{$locale}");
    expect($clearance->refresh()->only('declaration_no', 'fee_usd'))->toBe(['declaration_no' => 'D-2042', 'fee_usd' => '150.00'])
        ->and($clearance->shipment->refresh()->status)->toBe(ShipmentStatus::CustomsCleared);
})->with(['ar', 'en']);

it('lets a broker add a photo and take it out again', function () {
    openCustoms('ar');
    $clearance = customsTruck('سائق تجريبي أول المثال');
    asPartner($this->broker);
    // Where Livewire keeps uploads during tests.
    Storage::fake('tmp-for-tests');
    $photo = tempnam(sys_get_temp_dir(), 'declaration').'.jpg';
    imagejpeg(imagecreatetruecolor(900, 1200), $photo);

    $page = visit("/ar/account/{$this->broker->code}/clearances/{$clearance->public_id}")->resize(390, 844)->wait(0.8);
    $page->click('[data-add] summary')->wait(0.3)->fill('#f-number', 'D-2042')->attach('#f-file', $photo)->wait(1.5)->click('[data-add-save]')->wait(2);
    $paper = $clearance->papers()->where('kind', CustomsPaperKind::Declaration)->sole();
    $page->assertPresent("[data-item=\"declaration-{$paper->public_id}\"]")->click("[data-item=\"declaration-{$paper->public_id}\"] [data-remove]")->wait(0.3)
        ->click("[data-item=\"declaration-{$paper->public_id}\"] [data-yes]")->wait(1.2)->assertMissing("[data-item=\"declaration-{$paper->public_id}\"]")->assertNoJavaScriptErrors();
    expect($clearance->papers()->where('kind', CustomsPaperKind::Declaration)->exists())->toBeFalse();
});

it('shows the driver at the border when the road is open', function (string $locale) {
    openCustoms();
    $clearance = customsTruck('سائق تجريبي أول المثال');
    app(MoveClearance::class)->submit($clearance, $this->by, 'D-2042');
    $this->actingAs($clearance->shipment->driver->user);

    $page = driverAt('#trip', $locale)->wait(0.8)->assertPresent('[data-customs="working"]')->assertSeeIn('[data-customs] [data-number]', 'D-2042');
    driverScreen($page, "driver-customs-working-{$locale}-mobile");
    app(MoveClearance::class)->clear($clearance, $this->by);
    $page = driverAt('#trip', $locale, $page)->wait(1)->assertPresent('[data-customs="cleared"]')->assertAttribute('[data-view="trip"]', 'data-status', 'customs_cleared');
    driverScreen($page, "driver-customs-cleared-{$locale}-mobile");
    $page->click('[data-step]')->wait(1.2)->assertMissing('[data-customs]')->assertAttribute('[data-view="trip"]', 'data-status', 'in_transit');
    expect($clearance->shipment->refresh()->status)->toBe(ShipmentStatus::InTransit);
})->with(['ar', 'en']);

it('gives the office the whole file, its cost and its settings', function (string $locale) {
    openCustoms();
    $clearance = customsTruck('سائق تجريبي أول المثال');
    app(MoveClearance::class)->ask(app(MoveClearance::class)->submit($clearance, $this->by, 'D-2042'), $this->by, 'يطلبون شهادة المنشأ الأصلية');
    foreach (['D-2040' => '150.00', 'D-2041' => '170.00'] as $number => $fee) {
        app(MoveClearance::class)->clear(customsTruck('سائق تجريبي آخر المثال'), $this->by, $number, $fee);
    }
    customsTruck('سائق تجريبي جديد المثال', ShipmentStatus::Loaded);
    $this->actingAs($this->office);
    visit(route('filament.admin.language', $locale))->assertScript('document.documentElement.lang', $locale);

    foreach (['list' => CustomsClearanceResource::getUrl().'?tab=all', 'file' => CustomsClearanceResource::getUrl('view', ['record' => $clearance]), 'settings' => ManageCustomsSettings::getUrl()] as $name => $url) {
        $page = visit($url)->resize(1440, 900)->wait(1)->assertNoJavaScriptErrors();
        $page->screenshot(true, "admin-customs-{$name}-{$locale}-desktop")->resize(390, 844)->wait(0.5)
            ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)->screenshot(true, "admin-customs-{$name}-{$locale}-mobile");
    }

    // Cleared from the admin, in the browser.
    if ($locale === 'ar') {
        $page = visit(CustomsClearanceResource::getUrl('view', ['record' => $clearance]))->resize(1440, 900)->wait(1);
        $page->click('button:has-text("'.__('customs.actions.clear').'")')->wait(1)->screenshot(false, 'admin-customs-clear-ar-desktop')->click('.fi-modal-window button[type="submit"]')->wait(1.5);
        expect($clearance->refresh()->status)->toBe(ClearanceStatus::Cleared);
    }
})->with(['ar', 'en']);
