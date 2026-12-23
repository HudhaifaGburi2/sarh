<?php

/*
 * The drivers' bot in the admin's test chat: registration with one photo and a few taps, the
 * list of chats and the settings. Screenshots for docs/screenshots/step-10, 12 and 15 land in
 * tests/Browser/Screenshots. Every name, plate and number here is invented.
 */

use App\Certificates\ConfirmCertificate;
use App\Enums\DriverStatus;
use App\Enums\PaymentMethod;
use App\Enums\ShipmentStatus;
use App\Filament\Pages\ManageBotSettings;
use App\Filament\Pages\WhatsAppSimulator;
use App\Filament\Resources\WhatsAppChats\WhatsAppChatResource;
use App\Models\Driver;
use App\Models\Load;
use App\Models\Shipment;
use App\Models\ShipmentPaper;
use App\Models\Site;
use App\Settings\BotSettings;
use App\Shipments\Pay\PayDriver;
use App\Support\Origin;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    config(['sarh.features.whatsapp_bot' => true, 'sarh.whatsapp.gateway' => 'simulator']);
    Storage::fake(Driver::DISK);
    Storage::fake(ShipmentPaper::DISK);
    Storage::fake('local');
    Storage::fake('tmp-for-tests'); // Livewire's uploads while testing
    fakePaperReader()->change = ['national_id' => '10000000001'];
    $settings = app(BotSettings::class);
    $settings->support_phone_e164 = '+9647800000009';
    $settings->save();
    $admin = staff('admin');
    $admin->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP', 'name' => 'Sarh Admin'])->save();
    $this->actingAs($admin);
});

it('registers a driver in the test chat and shows the chat to staff', function (string $locale) {
    demoCatalogue();
    visit(route('filament.admin.language', $locale))->assertScript('document.documentElement.lang', $locale);

    $page = visit(WhatsAppSimulator::getUrl())->resize(1440, 900)->wait(1)->fill('#sim-text', 'هلا')->click('#sim-send')->wait(1)
        ->assertPresent('[data-button="reg.blank"]')
        ->assertScript('[...document.querySelectorAll("#sim-chat img")].every((img) => img.complete && img.naturalWidth > 0)', true);
    $page->screenshot(true, "bot-welcome-{$locale}-desktop");
    $page->resize(390, 844)->wait(0.5)->screenshot(true, "bot-welcome-{$locale}-mobile");

    $page->attach('#sim-photo', resource_path('images/source/placeholder-horizon.jpg'))->wait(2.5)->assertSeeIn('#sim-chat', '10000000001');
    $page->screenshot(true, "bot-question-{$locale}-mobile");
    $page->fill('#sim-text', '100000000001')->click('#sim-send')->wait(1)->assertPresent('[data-button="reg.right"]');
    $page->screenshot(true, "bot-check-{$locale}-mobile");
    $page->click('[data-button="reg.right"]')->wait(1)->click('#sim-chat [data-from="bot"]:last-of-type summary')->click('[data-button="reg.carry:all"]')->wait(1)
        ->click('[data-button="reg.go:both"]')->wait(1)->assertPresent('[data-button="reg.papers"]');
    expect(Driver::query()->sole()->status)->toBe(DriverStatus::Submitted);
    $page->click('#sim-voice')->wait(1)->assertPresent('#sim-chat a[href^="https://wa.me/9647800000009"]')->assertNoJavaScriptErrors();
    $page->screenshot(true, "bot-submitted-{$locale}-mobile");
    $page->resize(1440, 900)->wait(0.5)->screenshot(true, "bot-submitted-{$locale}-desktop");

    $page = visit(WhatsAppChatResource::getUrl())->resize(1440, 900)->wait(1)->assertSee('سائق تجريبي أول المثال')->assertNoJavaScriptErrors();
    $page->screenshot(false, "bot-chats-{$locale}-desktop");
    $page->resize(390, 844)->wait(0.5)->screenshot(true, "bot-chats-{$locale}-mobile");
    visit(ManageBotSettings::getUrl())->resize(1440, 900)->wait(1)->assertNoJavaScriptErrors()->screenshot(false, "bot-settings-{$locale}-desktop");
})->with(['ar', 'en']);

it('takes a load and drives it in the test chat', function (string $locale) {
    $grade = demoCatalogue();
    $load = Load::factory()->open(2)->create([
        'product_id' => $grade->id, 'loading_from' => now()->addDays(2),
        'loading_site_id' => Site::factory()->create(['name' => 'موقع تحميل تجريبي', 'city' => 'بيجي', 'contact_name' => 'مسؤول تجريبي', 'contact_phone_e164' => '+9647800000010']),
        'destination_site_id' => Site::factory()->create(['name' => 'موقع تسليم تجريبي', 'city' => 'عمّان', 'country_iso3' => 'JOR']),
    ]);
    $second = Load::factory()->open(5)->create(['product_id' => $grade->id, 'loading_from' => now()->addDays(4)]);
    $driver = driverFor($load, ['reading_consent_at' => now()]);
    $driver->user->update(['phone_e164' => '+9647700000001', 'locale' => $locale]);
    visit(route('filament.admin.language', $locale))->assertScript('document.documentElement.lang', $locale);

    $page = visit(WhatsAppSimulator::getUrl())->resize(390, 844)->wait(1)->fill('#sim-text', $locale === 'ar' ? 'النقلات' : 'loads')->click('#sim-send')->wait(1)
        ->click('#sim-chat summary')->assertPresent("[data-button=\"load.show:{$second->id}\"]");
    $page->screenshot(true, "bot-loads-{$locale}-mobile");
    $page->fill('#sim-text', __('bot.loads.want', ['number' => $load->id], $locale))->click('#sim-send')->wait(1)->assertPresent("[data-button=\"load.take:{$load->id}\"]");
    $page->screenshot(true, "bot-load-{$locale}-mobile");
    $page->click("[data-button=\"load.take:{$load->id}\"]")->wait(1);
    $trip = Shipment::query()->sole();
    $page->assertPresent("[data-button=\"trip.at_loading:{$trip->tracking_no}\"]")->screenshot(true, "bot-trip-{$locale}-mobile");
    $page->click("[data-button=\"trip.at_loading:{$trip->tracking_no}\"]")->wait(1);
    $photo = resource_path('images/source/placeholder-horizon.jpg');
    $page->attach('#sim-photo', $photo)->wait(2.5)->assertPresent("[data-button=\"trip.at_border:{$trip->tracking_no}\"]")->screenshot(true, "bot-certificate-{$locale}-mobile");
    app(ConfirmCertificate::class)($trip->certificate()->sole(), Origin::staff(auth()->user()));
    // The news of it came by itself.
    $page = visit(WhatsAppSimulator::getUrl())->resize(390, 844)->wait(1)->assertSee(__('bot.trip.loaded', [], $locale));

    foreach (['at_border', 'in_transit', 'arrived'] as $step) {
        $page->click("#sim-chat [data-from=\"bot\"]:last-of-type [data-button=\"trip.{$step}:{$trip->tracking_no}\"]")->wait(1);
    }

    $page->assertPresent("[data-button=\"trip.delivered:{$trip->tracking_no}\"]")->screenshot(true, "bot-arrived-{$locale}-mobile");
    $page->attach('#sim-photo', $photo)->wait(2.5);
    expect($trip->refresh()->status)->toBe(ShipmentStatus::Delivered);
    app(PayDriver::class)($trip, '1000.00', PaymentMethod::Cash, now(), Origin::staff(auth()->user()));
    $page = visit(WhatsAppSimulator::getUrl())->resize(390, 844)->wait(1)->assertNoJavaScriptErrors();
    $page->screenshot(true, "bot-paid-{$locale}-mobile");
    $page->resize(1440, 900)->wait(0.5)->screenshot(true, "bot-paid-{$locale}-desktop");

    visit(ManageBotSettings::getUrl())->resize(1440, 900)->wait(1)->assertNoJavaScriptErrors()->screenshot(true, "bot-loads-settings-{$locale}-desktop");
})->with(['ar', 'en']);
