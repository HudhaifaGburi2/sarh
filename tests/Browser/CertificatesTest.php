<?php

/*
 * البوجر: the driver's photo of it, what staff see of it, and the manufacturer's Excel sheet.
 * Screenshots for docs/screenshots/step-13 land in tests/Browser/Screenshots. Every name and
 * number here is invented.
 */

use App\Certificates\Sheet\Columns;
use App\Certificates\Sheet\ImportSheet;
use App\Enums\DriverStatus;
use App\Enums\ShipmentPaperKind;
use App\Enums\ShipmentStatus;
use App\Enums\Source;
use App\Filament\Resources\LoadingCertificates\LoadingCertificateResource;
use App\Filament\Resources\SheetImports\SheetImportResource;
use App\Filament\Resources\Shipments\ShipmentResource;
use App\Jobs\ReadShipmentPaper;
use App\Models\Driver;
use App\Models\Product;
use App\Models\Shipment;
use App\Models\Site;
use App\Shipments\Papers\SendPaper;
use App\Support\Origin;
use Illuminate\Support\Facades\Queue;
use Tests\Support\Spreadsheet;

const CERTIFICATE_PHOTO = 'images/source/placeholder-horizon.jpg';

beforeEach(function (): void {
    config(['sarh.features.driver_app' => true]);
    demoCatalogue();
    $this->reader = fakePaperReader();
});

function certificateTrip(Site $site, string $name, ShipmentStatus $status = ShipmentStatus::AtLoading): Shipment
{
    $driver = Driver::factory()->complete(DriverStatus::Approved)->create(['full_name' => $name, 'reading_consent_at' => now()]);

    return Shipment::factory()->driven($status, $driver)->create([
        'loading_site_id' => $site->id, 'product_id' => Product::query()->where('slug', '60-70')->value('id') ?? Product::query()->value('id'),
    ]);
}

it('lets the driver photograph the certificate and drive on', function (string $locale) {
    $site = Site::factory()->create(['name' => 'معمل بيجي التجريبي', 'city' => 'بيجي', 'contact_name' => 'أبو تجربة', 'contact_phone_e164' => '+9647700000009']);
    $trip = certificateTrip($site, 'سائق تجريبي أول المثال');
    $this->actingAs($trip->driver->user);
    $page = driverAt('trip', $locale)->assertPresent('[data-certificate="wanted"]')->assertMissing('[data-step]');
    driverScreen($page, "driver-certificate-{$locale}-mobile");

    // Something else on the photo: asked once more, then it is enough to drive on.
    $this->reader->found = false;
    $page->attach('[data-take-certificate]', resource_path(CERTIFICATE_PHOTO))->wait(2.5)->assertPresent('[data-certificate="again"]')->assertMissing('[data-step]');
    driverScreen($page, "driver-certificate-again-{$locale}-mobile");
    $this->reader->found = true;
    $page->attach('[data-take-certificate]', resource_path(CERTIFICATE_PHOTO))->wait(2.5)->assertPresent('[data-certificate="sent"]')->assertVisible('[data-step]')->assertMissing('[data-leave]');
    driverScreen($page, "driver-certificate-sent-{$locale}-mobile");
    $page->click('[data-step]')->wait(1.2)->assertPresent('[data-status="at_border"]');

    giveCertificate($trip, ['number' => 'P-7001', 'netKg' => 34000, 'volumeL' => 33000, 'seals' => ['5001', '5002', '5003', '5004']]);
    driverAt('trip', $locale, $page)->assertPresent('[data-certificate="confirmed"]')->assertMissing('[data-take-certificate]');
    driverScreen($page, "driver-certificate-confirmed-{$locale}-mobile");
    $page->resize(1440, 900)->wait(0.3);
    driverScreen($page, "driver-certificate-confirmed-{$locale}-desktop");
})->with(['ar', 'en']);

it('hears the answer by itself while the photo is being read', function () {
    Queue::fake();
    $trip = certificateTrip(Site::factory()->create(), 'سائق تجريبي أول المثال');
    $this->actingAs($trip->driver->user);
    $page = driverAt('trip')->attach('[data-take-certificate]', resource_path(CERTIFICATE_PHOTO))->wait(1.5)->assertPresent('[data-certificate="reading"]')->assertVisible('[data-step]');
    driverScreen($page, 'driver-certificate-reading-ar-mobile');

    $this->reader->found = false;
    app()->call([new ReadShipmentPaper($trip->papers()->sole()), 'handle']);
    $page->wait(4)->assertPresent('[data-certificate="again"]');
});

it('shows that the photo button waits while the step is still being sent', function () {
    $trip = certificateTrip(Site::factory()->create(), 'سائق تجريبي أول المثال', ShipmentStatus::Assigned);
    $this->actingAs($trip->driver->user);
    $page = driverAt('trip');
    $page->script(<<<'JS'
        (() => {
            const send = window.fetch;
            window.fetch = async (url, options) => {
                if (String(url).endsWith('/steps')) await new Promise((resolve) => { setTimeout(resolve, 2500); });
                return send(url, options);
            };
        })()
        JS);
    $opacity = fn (): string => $page->script("getComputedStyle(document.querySelector('[data-take-certificate]').closest('label')).opacity");

    $page->click('[data-step]')->wait(0.8)->assertPresent('[data-certificate="wanted"]');
    expect($opacity())->toBe('0.6');
    $page->wait(3);
    expect($opacity())->toBe('1');
});

it('shows staff what the photo and the manufacturer say, and the returned sheet', function (string $locale) {
    $admin = staff('admin');
    $admin->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP', 'name' => 'Sarh Admin'])->save();
    $site = Site::factory()->create(['name' => $locale === 'ar' ? 'معمل بيجي التجريبي' : 'Example Refinery, Baiji']);
    $trips = array_map(fn (int $i) => certificateTrip($site, $locale === 'ar' ? "سائق تجريبي {$i} المثال" : "Example Driver {$i}"), range(1, 5));
    $by = asDriver($trips[0]->driver);
    app(SendPaper::class)($trips[0]->load('driver.user'), ShipmentPaperKind::Certificate, resource_path(CERTIFICATE_PHOTO), $by);
    $row = fn (Shipment $trip, string $number, int $kg): array => [
        '', $number, now('Asia/Baghdad')->toDateString(), $trip->driver->full_name, $trip->vehicle->plate_number, '', 33000, $kg, '', '', "{$kg}1", "{$kg}2", "{$kg}3", "{$kg}4", '', $trip->tracking_no,
    ];
    $sheet = app(ImportSheet::class)($site, Spreadsheet::store([
        Columns::headings(), $row($trips[0], 'P-7001', 33500), $row($trips[1], 'P-7002', 34010), $row($trips[2], 'P-7003', 20000), $row($trips[3], 'P-7002', 33990),
        ['', 'P-7009', '', '', '99999', '', '', 34000],
    ]), $locale === 'ar' ? 'بوجر اليوم.xlsx' : 'certificates-today.xlsx', new Origin($admin, Source::Excel));

    $this->actingAs($admin);
    visit(route('filament.admin.language', $locale))->assertScript('document.documentElement.lang', $locale);
    $page = visit(LoadingCertificateResource::getUrl())->resize(1440, 900)->wait(1)->assertNoJavaScriptErrors();
    $page->screenshot(true, "admin-certificates-{$locale}-desktop");
    $page->navigate(SheetImportResource::getUrl('view', ['record' => $sheet]))->wait(1)->assertNoJavaScriptErrors()->screenshot(true, "admin-sheet-{$locale}-desktop");
    $page->navigate(ShipmentResource::getUrl('view', ['record' => $trips[0]]))->wait(1)->assertPresent('[data-certificate="needs_review"]')->assertPresent('[data-row="net_kg"][data-differs]')
        ->assertNoJavaScriptErrors()->screenshot(true, "admin-certificate-{$locale}-desktop");
    $page->resize(390, 844)->wait(0.5)->screenshot(true, "admin-certificate-{$locale}-mobile");
    $page->navigate(LoadingCertificateResource::getUrl())->wait(1)->screenshot(true, "admin-certificates-{$locale}-mobile");
})->with(['ar', 'en']);

it('takes the slip of the factory scale beside the certificate, also without internet', function (string $locale) {
    $trip = certificateTrip(Site::factory()->create(['name' => 'معمل بيجي التجريبي', 'city' => 'بيجي']), 'سائق تجريبي أول المثال', ShipmentStatus::Assigned);
    $this->actingAs($trip->driver->user);
    $page = driverAt('trip', $locale)->assertMissing('[data-weigh-slip]');
    phoneOffline($page)->click('[data-step]')->wait(0.8)->assertPresent('[data-weigh-slip="wanted"]');
    $page->attach('[data-take-weigh-slip]', resource_path(CERTIFICATE_PHOTO))->wait(1.5)->assertPresent('[data-weigh-slip="unsent"]')->assertPresent('[data-certificate="wanted"]');
    driverScreen($page, "driver-weigh-slip-offline-{$locale}-mobile");
    expect($trip->papers()->count())->toBe(0);
    phoneOnline($page)->wait(4)->assertPresent('[data-weigh-slip="sent"]')->assertPresent('[data-certificate="wanted"]');
    driverScreen($page, "driver-weigh-slip-{$locale}-mobile");
    expect($trip->weighSlip()->sole()->net_kg)->toBe(33950);
    $page->resize(1440, 900)->wait(0.3);
    driverScreen($page, "driver-weigh-slip-{$locale}-desktop");
})->with(['ar', 'en']);

it('lets staff compare the slip of the scale with its photo and confirm the weight', function (string $locale) {
    $admin = staff('admin');
    $admin->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP', 'name' => 'Sarh Admin'])->save();
    $trip = certificateTrip(Site::factory()->create(['name' => $locale === 'ar' ? 'معمل بيجي التجريبي' : 'Example Refinery, Baiji']), $locale === 'ar' ? 'سائق تجريبي أول المثال' : 'Example Driver');
    giveCertificate($trip, ['netKg' => 34000]);
    app(SendPaper::class)($trip->refresh()->load('driver.user'), ShipmentPaperKind::WeighSlip, resource_path(CERTIFICATE_PHOTO), asDriver($trip->driver));

    $this->actingAs($admin);
    visit(route('filament.admin.language', $locale))->assertScript('document.documentElement.lang', $locale);
    $page = visit(ShipmentResource::getUrl('view', ['record' => $trip]))->resize(1440, 900)->wait(1)->assertPresent('[data-weigh-slip="waiting"]')->assertPresent('[data-weigh-slip] [data-problems]')
        ->assertNoJavaScriptErrors()->screenshot(true, "admin-weigh-slip-{$locale}-desktop");
    $page->resize(390, 844)->wait(0.5)->screenshot(true, "admin-weigh-slip-{$locale}-mobile");
    $page->resize(1440, 900)->wait(0.3)->click(__('weighing.actions.confirm', locale: $locale))->wait(1)->screenshot(false, "admin-weigh-slip-form-{$locale}-desktop");
    $page->click('.fi-modal-footer button[type="submit"]')->wait(1.5)->assertPresent('[data-weigh-slip="confirmed"]')->assertNoJavaScriptErrors();
    expect($trip->refresh()->loadedKg())->toBe(33950);
})->with(['ar', 'en']);
