<?php

/*
 * استمارة السائق on the driver's page in the admin: what was read beside its photo, and the file it fills.
 * Screenshots for docs/screenshots/step-28 land in tests/Browser/Screenshots. Every name and number is invented.
 */

use App\Drivers\Reading\DriverPapers;
use App\Enums\DriverDocument;
use App\Filament\Resources\Drivers\DriverResource;
use App\Models\Driver;

it('fills the file from the form after staff correct it beside the photo', function (string $locale) {
    demoCatalogue();
    $reader = fakePaperReader();
    $reader->ready = false;
    $driver = Driver::factory()->create(['full_name' => null, 'reading_consent_at' => now()]);
    $driver->syncDestinations(config('sarh.driver_countries'));
    $driver->addMedia(public_path('bot/form-example.png'))->preservingOriginal()->toMediaCollection(DriverDocument::DriverForm->value);
    app(DriverPapers::class)->request($driver->load('media'), DriverDocument::DriverForm);

    $admin = staff('admin');
    $admin->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP', 'name' => 'Sarh Admin'])->save();
    $this->actingAs($admin);
    visit(route('filament.admin.language', $locale))->assertScript('document.documentElement.lang', $locale);
    $page = visit(DriverResource::getUrl('view', ['record' => $driver]))->resize(1440, 900)->wait(1)
        ->assertPresent('[data-form-reading="failed"]')->assertNoJavaScriptErrors()->screenshot(true, "admin-form-not-read-{$locale}-desktop");

    $reader->ready = true;
    $reader->change = ['national_id' => '10000000001'];
    $reader->problems = ['national_id' => 'check', 'make' => 'unreadable'];
    $page->click(__('logistics.reading.again', locale: $locale))->wait(1.5)->assertPresent('[data-form-reading="doubts"]');
    $page->click(__('logistics.reading.check', locale: $locale))->wait(1.5)->assertPresent('[data-form-photo] img')
        ->assertScript('document.querySelector("[data-form-photo] img").naturalWidth > 0')->screenshot(false, "admin-form-check-{$locale}-desktop");
    $page->resize(390, 844)->wait(0.5)->screenshot(false, "admin-form-check-{$locale}-mobile");
    $page->resize(1440, 900)->wait(0.3)->fill('input[id$="rows.national_id"]', '100000000001')->click('.fi-modal-footer button[type="submit"]')->wait(1.5)
        ->assertPresent('[data-form-reading="confirmed"]')->assertNoJavaScriptErrors()->screenshot(true, "admin-form-filled-{$locale}-desktop");
    $page->resize(390, 844)->wait(0.5)->screenshot(true, "admin-form-filled-{$locale}-mobile");
    expect($driver->refresh()->privateDetails->national_id)->toBe('100000000001')->and($driver->vehicle->plate_number)->toBe('90001');
})->with(['ar', 'en']);
