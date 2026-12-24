<?php

/*
 * The driver app from the first screen to an approved driver, the merchant's page and the
 * drivers in the admin. Screenshots for docs/screenshots/step-09 land in
 * tests/Browser/Screenshots. Every name, plate and number here is invented.
 */

use App\Enums\DriverDocument;
use App\Enums\DriverStatus;
use App\Enums\ReadingStatus;
use App\Enums\TruckBody;
use App\Filament\Resources\Drivers\DriverResource;
use App\Jobs\ReadDriverPaper;
use App\Models\Driver;
use App\Models\Load;
use App\Models\Product;
use App\Models\QuoteRequest;
use App\Models\Vehicle;
use App\PhoneLogin\OtpChannel;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ArrayOtpChannel;

beforeEach(function () {
    config(['sarh.features.driver_app' => true, 'sarh.features.client_portal' => true]);
    app()->instance(OtpChannel::class, new ArrayOtpChannel);
    Storage::fake(Driver::DISK);
    $this->reader = fakePaperReader();
});

/** Signs in with a new number and stops at the paper form. */
function signInDriver(string $locale): mixed
{
    $page = visit(driverPath($locale))->resize(390, 844)->wait(1)->fill('#d-phone', '0770 000 0001')->click('[data-send]')->wait(0.8);

    return $page->fill('#d-code', end(ArrayOtpChannel::$codes))->click('[data-verify]')->wait(1)->assertPresent('[data-view="paper"][data-reading="none"]');
}

const SAMPLE_PHOTO = 'images/source/placeholder-horizon.jpg';

it('sends a corrected file again right after a new photo of the form', function () {
    demoCatalogue();
    $driver = Driver::factory()->complete(DriverStatus::Rejected)->create(['rejection_reason' => 'صورة الاستمارة غير واضحة']);
    driverPhoto($driver, DriverDocument::DriverForm);
    $this->actingAs($driver->user);

    $page = driverAt('#photos')->assertPresent('[data-step="photos"]');
    $page->attach('[data-document="driver_form"] input', resource_path(SAMPLE_PHOTO))->wait(2.5)
        ->click('[data-confirm]')->wait(1.2)->assertPresent('[data-step="photos"]')
        ->click('[data-submit]')->wait(1)->assertPresent('[data-view="home"][data-status="submitted"]');
});

it('registers a driver from a photo of the paper form', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);
    demoCatalogue();
    // The number on the paper is a digit short, and the licence's expiry date is unreadable.
    $this->reader->change = ['national_id' => '10000000001', 'licence_expires_on' => ''];
    $this->reader->problems = ['national_id' => 'check', 'licence_expires_on' => 'unreadable'];
    $next = now()->addYear()->format('Y-m-d');

    $page = visit(driverPath($locale))->resize(390, 844)->wait(1);
    driverScreen($page, "driver-welcome-{$locale}-mobile");
    $page->fill('#d-phone', '123')->click('[data-send]')->wait(0.7)
        ->assertAttribute('#d-phone', 'aria-invalid', 'true')
        ->fill('#d-phone', '0770 000 0001')->click('[data-send]')->wait(0.8)
        ->assertSeeIn('[data-view="code"]', '+9647700000001');
    driverScreen($page, "driver-code-{$locale}-mobile");
    $page->fill('#d-code', end(ArrayOtpChannel::$codes))->click('[data-verify]')->wait(1)
        ->assertPresent('[data-view="paper"][data-reading="none"]');
    driverScreen($page, "driver-form-{$locale}-mobile");

    // One photo, one question.
    $page->attach('[data-take-form] input', resource_path(SAMPLE_PHOTO))->wait(2.5)
        ->assertPresent('[data-check="driver_form"]')->assertScript('document.querySelectorAll("[data-question]").length', 1)
        ->assertValue('#q-national_id', '10000000001');
    driverScreen($page, "driver-check-{$locale}-mobile");
    $page->click('[data-confirm]')->wait(0.8)->assertPresent('[data-check="driver_form"]')
        ->click('[data-check] details summary')->wait(0.3)->click('[data-row="colour"] [data-edit]')->wait(0.3)->fill('#q-colour', 'أزرق')
        ->fill('#q-national_id', '1000 0000 0001')->click('[data-confirm]')->wait(1.2)
        ->assertPresent('[data-step="work"]')->assertVisible('[data-body]')->click('[data-body] [value="flatbed"]')->click('[data-country="JOR"]');
    $page->script('document.querySelector("[data-all]").click()');
    driverScreen($page, "driver-work-{$locale}-mobile");

    // The other papers are a choice: the file can be sent without them.
    $page->click('[data-save]')->wait(1)->assertPresent('[data-step="photos"]')->assertVisible('[data-submit]');
    $page->attach('[data-document="driving_licence"] input', resource_path(SAMPLE_PHOTO))->wait(2.5)
        ->assertVisible('#q-licence_expires_on')->assertMissing('#q-licence_no');
    driverScreen($page, "driver-photos-{$locale}-mobile");
    $page->fill('#q-licence_expires_on', $next)->click('[data-check="driving_licence"] button[type="submit"]')->wait(1)
        ->assertMissing('#q-licence_expires_on')
        ->click('[data-submit]')->wait(1)->assertPresent('[data-view="home"][data-status="submitted"]')
        ->assertPresent('[data-add-later] [data-document="passport"]');
    driverScreen($page, "driver-submitted-{$locale}-mobile");
    $page->attach('[data-add-later] [data-document="passport"] input', resource_path(SAMPLE_PHOTO))
        ->assertVisible('[data-add-later] [data-document="passport"] [data-received]')->assertNoJavaScriptErrors();

    $driver = Driver::sole();
    expect($driver->status)->toBe(DriverStatus::Submitted)->and($driver->products)->not->toBeEmpty()
        ->and($driver->vehicle->colour)->toBe('أزرق')->and($driver->vehicle->body)->toBe(TruckBody::Flatbed)->and($driver->privateDetails->national_id)->toBe('100000000001')
        ->and($driver->licence_expires_on->format('Y-m-d'))->toBe($next)->and($driver->document(DriverDocument::Passport))->not->toBeNull();
})->with(['ar', 'en']);

it('does not ask for another photo when nothing can read it', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);
    demoCatalogue();
    $this->reader->ready = false;
    $page = signInDriver($locale)->attach('[data-take-form] input', resource_path(SAMPLE_PHOTO))->wait(2.5)
        ->assertVisible('[data-by-hand]')->assertMissing('[data-take-form]')->assertSee(__('driver.paper.kept'));
    driverScreen($page, "driver-by-hand-{$locale}-mobile");
    $page->click('[data-type]')->wait(0.8)->assertPresent('[data-step="personal"]')->assertNoJavaScriptErrors();
})->with(['ar', 'en']);

it('registers a Syrian driver, who is not asked for Iraqi numbers', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);
    demoCatalogue();
    $this->reader->ready = false;
    $page = signInDriver($locale)->assertAttribute('[data-from-country="IRQ"]', 'aria-pressed', 'true')
        ->click('[data-from-country="SYR"]')->wait(0.8)->assertAttribute('[data-from-country="SYR"]', 'aria-pressed', 'true')
        ->attach('[data-take-form] input', resource_path(SAMPLE_PHOTO))->wait(2.5)->click('[data-type]')->wait(0.8)
        ->assertPresent('[data-step="personal"]')->assertMissing('#d-governorate')
        ->fill('#d-full-name', $locale === 'ar' ? 'سائق تجريبي أول' : 'Example Driver One')->fill('#d-birth-date', '1985-05-05')
        ->fill('#d-address', 'Example street 1')->fill('#d-national-id', '01020000001');
    driverScreen($page, "driver-syria-personal-{$locale}-mobile");
    $page->click('[data-save]')->wait(1)->assertPresent('[data-step="truck"]')->assertMissing('#d-plate-letter')->assertMissing('#d-tank-capacity-l')
        ->fill('#d-plate-number', '900001_81')->fill('#d-make', 'Volvo')->fill('#d-registration-no', 'REG-1')
        ->fill('#d-registration-expires-on', now()->addYear()->format('Y-m-d'));
    driverScreen($page, "driver-syria-truck-{$locale}-mobile");
    $page->click('[data-save]')->wait(1)->assertPresent('[data-step="work"]')->assertMissing('[data-body]')->click('[data-country="IRQ"]');
    $page->script('document.querySelector("[data-all]").click()');
    $page->click('[data-save]')->wait(1)->assertPresent('[data-step="photos"]')->assertVisible('[data-submit]');

    // Coming back, the plate is one field again.
    $page->script('location.hash = "#truck"');
    $page->wait(1)->assertValue('#d-plate-number', '900001_81')->assertNoJavaScriptErrors();
    expect(Driver::sole()->vehicle)->body->toBe(TruckBody::Flatbed)->plate_country_iso3->toBe('SYR');
})->with(['ar', 'en']);

it('waits for the reading, and lets the driver type when it fails', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);
    demoCatalogue();
    Queue::fake();
    $page = signInDriver($locale)->attach('[data-take-form] input', resource_path(SAMPLE_PHOTO))->wait(2.5)
        ->assertPresent('[data-view="paper"][data-reading="queued"]');
    driverScreen($page, "driver-reading-{$locale}-mobile");

    // The screen asks again by itself.
    $this->reader->found = false;
    app()->call([new ReadDriverPaper(Driver::sole()->readings()->sole()), 'handle']);
    $page->wait(3.5)->assertPresent('[data-view="paper"][data-reading="failed"]');
    driverScreen($page, "driver-failed-{$locale}-mobile");

    $next = now()->addYear()->format('Y-m-d');
    $page->click('[data-type]')->wait(0.8)->assertPresent('[data-step="personal"]')
        ->click('[data-save]')->wait(0.7)->assertAttribute('#d-full-name', 'aria-invalid', 'true')
        ->fill('#d-full-name', $locale === 'ar' ? 'سائق تجريبي أول' : 'Example Driver One')
        ->fill('#d-birth-date', '1985-05-05')->select('#d-governorate', 'baghdad')
        ->fill('#d-address', 'Example street 1')->fill('#d-national-id', '1000 0000 0001');
    driverScreen($page, "driver-personal-{$locale}-mobile");
    $page->click('[data-save]')->wait(1)->assertPresent('[data-step="truck"]')
        ->fill('#d-plate-number', '90001')->fill('#d-plate-letter', 'X')->fill('#d-plate-region-code', '11')
        ->fill('#d-make', 'Volvo')->fill('#d-registration-no', 'REG-1')->fill('#d-registration-expires-on', $next);
    driverScreen($page, "driver-truck-{$locale}-mobile");

    // The phone's back button goes one step back, with what was saved.
    $page->script('history.back()');
    $page->wait(0.8)->assertPresent('[data-step="personal"]')->assertSeeIn('#d-national-id-hint', '0001');
    $page->script('history.forward()');
    $page->wait(0.8)->fill('#d-plate-number', '90001')->fill('#d-plate-letter', 'X')->fill('#d-plate-region-code', '11')
        ->fill('#d-make', 'Volvo')->fill('#d-registration-no', 'REG-1')->fill('#d-registration-expires-on', $next)
        ->click('[data-save]')->wait(1)->assertPresent('[data-step="work"]');
})->with(['ar', 'en']);

it('comes back to the code when the phone closed the app meanwhile', function () {
    $driver = Driver::factory()->complete(DriverStatus::Approved)->create();
    $driver->user->forceFill(['phone_e164' => '+9647700000001', 'phone_verified_at' => now()])->save();
    $load = Load::factory()->open()->create();

    $page = driverAt("load-{$load->id}")->fill('#d-phone', '0770 000 0001')->click('[data-send]')->wait(0.8)->assertVisible('#d-code');
    $page->navigate('/driver')->wait(1.5)->assertVisible('#d-code')->assertSeeIn('[data-view="code"]', '+9647700000001')
        ->fill('#d-code', end(ArrayOtpChannel::$codes))->click('[data-verify]')->wait(1.5)->assertPresent('[data-view="load"]')->assertSeeIn('[data-number]', (string) $load->id)
        ->assertNoJavaScriptErrors();

    // A number typed wrong can still be changed, and stays changed.
    $page->click('[data-tab="file"]')->wait(0.4)->click('[data-sign-out]')->wait(1)->assertValue('#d-phone', '')
        ->fill('#d-phone', '0770 000 0002')->click('[data-send]')->wait(0.8)->click('[data-view="code"] .link')->wait(0.3);
    $page->navigate('/driver')->wait(1.5)->assertVisible('#d-phone');
});

it('asks for a new code after a month', function () {
    $driver = Driver::factory()->complete(DriverStatus::Approved)->create();
    $driver->user->forceFill(['last_login_at' => now()])->save();
    $this->actingAs($driver->user);
    $page = visit('/driver')->resize(390, 844)->wait(1.5)->assertPresent('[data-status="approved"]');

    $driver->user->forceFill(['last_login_at' => now()->subDays(31)])->save();
    $page->navigate('/driver')->wait(1.5)->assertVisible('#d-phone')->assertSee(__('driver.signed_out', locale: 'ar'));
    driverScreen($page, 'driver-signed-out-ar-mobile');
});

it('shows an approved driver their page, and opens without internet', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);
    demoCatalogue();
    $driver = Driver::factory()->complete(DriverStatus::Approved)->create(['full_name' => $locale === 'ar' ? 'سائق تجريبي أول' : 'Example Driver One']);
    $driver->products()->attach(Product::query()->pluck('id'));
    $this->actingAs($driver->user);

    $page = visit(driverPath($locale))->resize(390, 844)->wait(1.5)->assertPresent('[data-status="approved"]')
        ->assertAttribute('[data-available]', 'aria-checked', 'false')
        ->click('[data-available]')->wait(0.8)->assertAttribute('[data-available]', 'aria-checked', 'true');
    driverScreen($page, "driver-home-{$locale}-mobile");
    expect($driver->refresh()->is_available)->toBeTrue();

    $page->click('[data-tab="file"]')->wait(0.5)->assertDontSee('100000000');
    driverScreen($page, "driver-file-{$locale}-mobile");
    $page->click('[data-edit-work]')->wait(0.8)->click('[data-country="TUR"]')->click('[data-save]')->wait(1)->assertPresent('[data-view="file"]');
    expect($driver->destinations())->toContain('TUR');

    // The service worker holds the page and nothing that answers for the driver.
    $page->assertScript('(async () => { await navigator.serviceWorker.ready; const names = await caches.keys(); const urls = (await Promise.all(names.map(async (n) => (await (await caches.open(n)).keys()).map((r) => new URL(r.url).pathname)))).flat(); return urls.includes("/driver") && !urls.some((u) => u.startsWith("/api")); })()', true)
        ->assertScript('JSON.stringify(localStorage).includes("+964")', false);

    $page->resize(1440, 900)->click('[data-tab="home"]')->wait(0.5);
    driverScreen($page, "driver-home-{$locale}-desktop");
    $page->click('[data-sign-out]')->wait(1)->assertVisible('#d-phone')->assertScript('localStorage.getItem("sarh.driver.me")', null);
})->with(['ar', 'en']);

it('shows a merchant their requests', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);
    demoCatalogue();
    QuoteRequest::factory()->count(2)->create(['phone_e164' => '+962790000001', 'company' => $locale === 'ar' ? 'شركة طرق تجريبية' : 'Example Roads Co.']);

    $page = visit("/{$locale}/account")->resize(1440, 900)->wait(0.5);
    $page->assertNoAccessibilityIssues(2)->screenshot(true, "account-sign-in-{$locale}-desktop");
    $page->fill('#f-phone', '+962790000001')->click('[data-account] button[type="submit"]')->wait(1)
        ->assertNoJavaScriptErrors()->fill('#f-code', end(ArrayOtpChannel::$codes))->click('[data-account] button[type="submit"]')->wait(1.5)
        ->assertPresent('[data-request]')->assertNoAccessibilityIssues(2)->assertNoJavaScriptErrors()
        ->screenshot(true, "account-{$locale}-desktop");
    $page->resize(390, 844)->wait(0.3)->screenshot(true, "account-{$locale}-mobile");
})->with(['ar', 'en']);

it('shows drivers in the admin', function (string $locale) {
    demoCatalogue();
    $admin = staff('admin');
    $admin->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP', 'name' => 'Sarh Admin'])->save();
    $names = $locale === 'ar' ? ['سائق تجريبي أول', 'سائق تجريبي ثان', 'سائق تجريبي ثالث'] : ['Example Driver One', 'Example Driver Two', 'Example Driver Three'];
    foreach ([DriverStatus::Approved, DriverStatus::Rejected, DriverStatus::Submitted] as $i => $status) {
        $driver = Driver::factory()->complete($status)->create(['full_name' => $names[$i]]);
    }
    $driver->products()->attach(Product::query()->limit(2)->pluck('id'));
    $driver->addMedia(UploadedFile::fake()->image('form.jpg'))->toMediaCollection(DriverDocument::DriverForm->value);
    $driver->readings()->create(['document' => DriverDocument::DriverForm, 'media_id' => 1, 'status' => ReadingStatus::Confirmed, 'corrected' => ['national_id', 'colour']]);
    Vehicle::query()->oldest('id')->first()->update(['registration_expires_on' => now()->addDays(10)]);

    $this->actingAs($admin);
    visit(route('filament.admin.language', $locale))->assertScript('document.documentElement.lang', $locale);
    $page = visit(DriverResource::getUrl())->resize(1440, 900)->wait(1)->assertSee($names[0]);
    $page->screenshot(false, "admin-drivers-{$locale}-desktop");
    $page->navigate(DriverResource::getUrl('view', ['record' => $driver]))->wait(1)->assertNoJavaScriptErrors()->screenshot(true, "admin-driver-{$locale}-desktop");
    $page->resize(390, 844)->wait(0.5)->screenshot(true, "admin-driver-{$locale}-mobile");
})->with(['ar', 'en']);
