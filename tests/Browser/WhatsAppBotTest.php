<?php

/*
 * The drivers' bot in the admin's test chat: registration with one photo and a few taps, the
 * list of chats and the settings. Screenshots for docs/screenshots/step-10, 12, 15, 21, 25, 26, 27, 32, 39, 43 and 44 land in
 * tests/Browser/Screenshots. Every name, plate and number here is invented.
 */

use App\Certificates\ConfirmCertificate;
use App\Enums\DriverStatus;
use App\Enums\OrganizationStatus;
use App\Enums\OrganizationType;
use App\Enums\PaymentMethod;
use App\Enums\ShipmentPaperKind;
use App\Enums\ShipmentStatus;
use App\Filament\Pages\ManageBotSettings;
use App\Filament\Pages\ManageSalesSettings;
use App\Filament\Pages\WhatsAppSimulator;
use App\Filament\Resources\WhatsAppChats\WhatsAppChatResource;
use App\Models\Driver;
use App\Models\Load;
use App\Models\Order;
use App\Models\Organization;
use App\Models\QuoteRequest;
use App\Models\Shipment;
use App\Models\ShipmentPaper;
use App\Models\Site;
use App\Models\User;
use App\PhoneLogin\PhoneLogin;
use App\Settings\BotSettings;
use App\Shipments\MoveShipment;
use App\Shipments\Papers\SendPaper;
use App\Shipments\Pay\PayDriver;
use App\Support\Origin;
use App\WhatsApp\GuideVideos;
use Illuminate\Http\UploadedFile;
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
    config(['sarh.features.driver_app' => true]);
    demoCatalogue();
    visit(route('filament.admin.language', $locale))->assertScript('document.documentElement.lang', $locale);

    $page = visit(WhatsAppSimulator::getUrl())->resize(1440, 900)->wait(1)->fill('#sim-text', $locale === 'ar' ? 'هلا' : 'hello')->click('#sim-send')->wait(1)
        ->assertPresent('[data-button="buy.driver"]')->assertPresent('[data-button="buy.quote"]')
        ->assertScript('[...document.querySelectorAll("#sim-chat img")].every((img) => img.complete && img.naturalWidth > 0)', true);
    $page->screenshot(true, "bot-welcome-{$locale}-desktop");
    $page->resize(390, 844)->wait(0.5)->screenshot(true, "bot-welcome-{$locale}-mobile");
    $page->click('[data-button="buy.driver"]')->wait(1)->assertPresent('[data-button="reg.blank"]');

    $page->attach('#sim-photo', resource_path('images/source/placeholder-horizon.jpg'))->wait(2.5)->assertSeeIn('#sim-chat', '10000000001');
    $page->screenshot(true, "bot-question-{$locale}-mobile");
    $page->fill('#sim-text', '100000000001')->click('#sim-send')->wait(1)->assertPresent('[data-button="reg.right"]');
    $page->screenshot(true, "bot-check-{$locale}-mobile");
    $page->click('[data-button="reg.right"]')->wait(1)->click('[data-button="reg.body:tank"]')->wait(1)->click('#sim-chat [data-from="bot"]:last-of-type summary');
    $page->screenshot(true, "bot-carries-{$locale}-mobile");
    $page->click('[data-button="reg.carry:all"]')->wait(1)
        ->click('#sim-chat [data-from="bot"]:last-of-type summary')->click('[data-button="reg.go:both"]')->wait(1)->assertPresent('#sim-chat a[href*="/driver"]');
    expect(Driver::query()->sole()->status)->toBe(DriverStatus::Submitted);
    $page->click('#sim-voice')->wait(1)->assertPresent('#sim-chat a[href^="https://wa.me/9647800000009"]')->assertNoJavaScriptErrors();
    $page->screenshot(true, "bot-submitted-{$locale}-mobile");
    $page->resize(1440, 900)->wait(0.5)->screenshot(true, "bot-submitted-{$locale}-desktop");

    $page = visit(WhatsAppChatResource::getUrl())->resize(1440, 900)->wait(1)->assertSee('سائق تجريبي أول المثال')->assertNoJavaScriptErrors();
    $page->screenshot(false, "bot-chats-{$locale}-desktop");
    $page->resize(390, 844)->wait(0.5)->screenshot(true, "bot-chats-{$locale}-mobile");
    visit(ManageBotSettings::getUrl())->resize(1440, 900)->wait(1)->assertNoJavaScriptErrors()->screenshot(false, "bot-settings-{$locale}-desktop");
})->with(['ar', 'en']);

it('greets a client from another country with the price request only, and changes the language', function (string $locale) {
    demoCatalogue();
    visit(route('filament.admin.language', $locale))->assertScript('document.documentElement.lang', $locale);
    $page = visit(WhatsAppSimulator::getUrl())->resize(1440, 900)->wait(1)->fill('#sim-phone', $locale === 'ar' ? '+962790000001' : '+4915100000001')->wait(0.5)
        ->fill('#sim-text', 'hi')->click('#sim-send')->wait(1)
        ->assertPresent('[data-button="buy.quote"]')->assertNotPresent('[data-button="buy.driver"]')->assertNoJavaScriptErrors();
    $page->screenshot(true, "bot-client-{$locale}-desktop");
    $page->resize(390, 844)->wait(0.5)->screenshot(true, "bot-client-{$locale}-mobile");
    $page->click('[data-button="lang.list"]')->wait(1)->click('#sim-chat summary');
    $page->wait(2.5)->assertPresent('#sim-chat details[open]'); // The chat refreshes every two seconds.
    $page->screenshot(true, "bot-languages-{$locale}-mobile");
    $page->resize(1440, 900)->wait(0.5)->screenshot(true, "bot-languages-{$locale}-desktop");
    $language = $locale === 'ar' ? 'hi' : 'zh';
    $page->resize(390, 844)->wait(0.5)->click("[data-button=\"lang.{$language}\"]")->wait(1)->assertSee(__('bot.buttons.quote', [], $language))
        ->click('#sim-chat [data-from="bot"]:last-of-type [data-button="buy.quote"]')->wait(1)->assertSee(__('bot.quote.product', [], $language))->assertNoJavaScriptErrors();
    $page->click('[data-button="quote.family:bitumen"]')->wait(1)->click('#sim-chat [data-from="bot"]:last-of-type summary')->assertSee(__('bot.quote.standard', [], $language));
    $page->screenshot(true, "bot-{$language}-mobile");
    $page->resize(1440, 900)->wait(0.5)->screenshot(true, "bot-{$language}-desktop");
})->with(['ar', 'en']);

it('greets Iraq with a hint to the other languages, and takes a request in Kurdish', function (string $locale) {
    demoCatalogue();
    visit(route('filament.admin.language', $locale))->assertScript('document.documentElement.lang', $locale);
    $page = visit(WhatsAppSimulator::getUrl())->resize(390, 844)->wait(1)->fill('#sim-text', $locale === 'ar' ? 'مرحبا' : 'hello')->click('#sim-send')->wait(1)
        ->assertSeeIn('#sim-chat', 'کوردی')->assertPresent('[data-button="buy.driver"]');
    $page->screenshot(true, "bot-hint-{$locale}-mobile");
    $page->resize(1440, 900)->wait(0.5)->screenshot(true, "bot-hint-{$locale}-desktop");
    $page->resize(390, 844)->wait(0.5)->fill('#sim-text', 'Language')->click('#sim-send')->wait(1)->click('#sim-chat [data-from="bot"]:last-of-type summary');
    $page->screenshot(true, "bot-iraq-languages-{$locale}-mobile");
    $page->click('[data-button="lang.ckb"]')->wait(1)->click('#sim-chat [data-from="bot"]:last-of-type [data-button="buy.quote"]')->wait(1)
        ->click('[data-button="quote.family:bitumen"]')->wait(1)->assertSee(__('bot.quote.standard', [], 'ckb'))->assertNoJavaScriptErrors();
    $page->screenshot(true, "bot-kurdish-{$locale}-mobile");
    $page->resize(1440, 900)->wait(0.5)->screenshot(true, "bot-kurdish-{$locale}-desktop");
})->with(['ar', 'en']);

it('takes a price request in the test chat', function (string $locale) {
    config(['sarh.features.client_portal' => true, 'sarh.features.driver_app' => true, 'sarh.phone_login.channel' => 'chat']);
    botSettings(['bot_phone_e164' => '+9647800000008']);
    $grade = demoCatalogue();
    // The phone has an account in this language already, but nobody has signed in with it.
    User::factory()->create(['email' => null, 'password' => null, 'phone_e164' => '+9647700000001', 'name' => '+9647700000001', 'locale' => $locale]);
    visit(route('filament.admin.language', $locale))->assertScript('document.documentElement.lang', $locale);

    $page = visit(WhatsAppSimulator::getUrl())->resize(390, 844)->wait(1)->fill('#sim-text', $locale === 'ar' ? 'مرحبا' : 'hello')->click('#sim-send')->wait(1)
        ->click('[data-button="buy.quote"]')->wait(1);
    $page->screenshot(true, "bot-quote-products-{$locale}-mobile");
    $page->resize(1440, 900)->wait(0.5)->screenshot(true, "bot-quote-products-{$locale}-desktop");
    $page->resize(390, 844)->wait(0.5)->click('[data-button="quote.family:bitumen"]')->wait(1)->click('#sim-chat [data-from="bot"]:last-of-type summary');
    $page->screenshot(true, "bot-quote-grades-{$locale}-mobile");
    $page->click('[data-button="quote.grade:60_70"]')->wait(1)->fill('#sim-text', '500')->click('#sim-send')->wait(1)
        ->click('#sim-chat [data-from="bot"]:last-of-type summary')->click('[data-button="quote.packing:'.$grade->packingTypes()->first()->key.'"]')->wait(1)
        ->click('#sim-chat [data-from="bot"]:last-of-type summary')->click('[data-button="quote.country:JOR"]')->wait(1)
        ->fill('#sim-text', $locale === 'ar' ? 'ميناء العقبة' : 'Aqaba port')->click('#sim-send')->wait(1)->assertPresent('[data-button="quote.send"]');
    $page->screenshot(true, "bot-quote-check-{$locale}-mobile");
    $page->click('[data-button="quote.send"]')->wait(1)->fill('#sim-text', 'شركة تجريبية')->click('#sim-send')->wait(1)
        ->fill('#sim-text', 'زبون تجريبي')->click('#sim-send')->wait(1)->assertPresent('#sim-chat [data-from="bot"]:last-of-type [data-button="human"]')->assertSee("/{$locale}/account")->assertNoJavaScriptErrors();
    $page->screenshot(true, "bot-quote-sent-{$locale}-mobile");
    $page->resize(1440, 900)->wait(0.5)->screenshot(true, "bot-quote-sent-{$locale}-desktop");
    expect(QuoteRequest::query()->sole()->company)->toBe('شركة تجريبية');
})->with(['ar', 'en']);

it('leads a client abroad to a numbered quotation, with a way back at every question', function (string $locale) {
    config(['sarh.features.client_portal' => true, 'sarh.phone_login.channel' => 'chat']);
    $packing = demoCatalogue()->packingTypes()->first()->key;
    visit(route('filament.admin.language', $locale))->assertScript('document.documentElement.lang', $locale);
    $last = '#sim-chat [data-from="bot"]:last-of-type';
    $page = visit(WhatsAppSimulator::getUrl())->resize(1440, 900)->wait(1)->fill('#sim-phone', $locale === 'ar' ? '+962790000001' : '+66810000001')->wait(0.5)
        ->fill('#sim-text', 'hi')->click('#sim-send')->wait(1)
        ->assertPresent('[data-button="buy.quote"]')->assertNotPresent('[data-button="human"]')->screenshot(true, "nav-menu-{$locale}-desktop");
    $page->resize(390, 844)->wait(0.5)->screenshot(true, "nav-menu-{$locale}-mobile");
    $page->click('[data-button="buy.quote"]')->wait(1)->click('[data-button="quote.family:bitumen"]')->wait(1)->click("{$last} summary")->screenshot(true, "nav-list-{$locale}-mobile");
    $page->click("{$last} [data-button=\"quote.grade:60_70\"]")->wait(1)->screenshot(true, "nav-question-{$locale}-mobile");
    $page->click("{$last} [data-button=\"quote.back\"]")->wait(1)->assertPresent("{$last} [data-button=\"quote.grade:any\"]")
        ->click("{$last} summary")->click("{$last} [data-button=\"quote.grade:60_70\"]")->wait(1)
        ->fill('#sim-text', '500')->click('#sim-send')->wait(1)->click("{$last} summary")->click("{$last} [data-button=\"quote.packing:{$packing}\"]")->wait(1)
        ->click("{$last} summary")->click("{$last} [data-button=\"quote.country:JOR\"]")->wait(1)->click("{$last} [data-button=\"quote.later\"]")->wait(1)
        ->assertPresent("{$last} [data-button=\"quote.back\"]")->screenshot(true, "nav-check-{$locale}-mobile");
    $page->click("{$last} [data-button=\"quote.send\"]")->wait(1)->fill('#sim-text', 'Test Trading')->click('#sim-send')->wait(1)->fill('#sim-text', 'Test Buyer')->click('#sim-send')->wait(1)
        ->assertPresent("{$last} [data-button=\"human\"]")->assertSee($locale === 'ar' ? '-JOR-000005-O' : '-THA-000003-O')->assertNoJavaScriptErrors()->screenshot(true, "nav-sent-{$locale}-mobile");
    $page->resize(1440, 900)->wait(0.5)->screenshot(true, "nav-sent-{$locale}-desktop");
    $page->click("{$last} [data-button=\"home\"]")->wait(1)->assertPresent("{$last} [data-button=\"human\"]");

    $page = visit(ManageSalesSettings::getUrl())->resize(1440, 900)->wait(1)->assertNoJavaScriptErrors()->screenshot(false, "nav-serials-{$locale}-desktop");
    $page->resize(390, 844)->wait(0.5)->screenshot(false, "nav-serials-{$locale}-mobile");
})->with(['ar', 'en']);

it('confirms a request of the website with the number of its offer and where it goes', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);
    config(['sarh.features.whatsapp_bot' => true, 'sarh.whatsapp.gateway' => 'simulator', 'sarh.features.client_portal' => true, 'sarh.phone_login.channel' => 'chat']);
    botSettings(['bot_phone_e164' => '+9647800000008']);
    $grade = demoCatalogue();
    $page = visit("/{$locale}/quote?product={$grade->id}")->resize(390, 844)->wait(1)->fill('#f-name', 'Test Buyer')->fill('#f-company', 'Test Trading')
        ->select('#f-country', 'IRQ')->fill('#f-destination', $locale === 'ar' ? 'العقبة' : 'Aqaba')->fill('#f-phone', '+9647700000001')->fill('#f-quantity', '1000')
        ->click('[data-quote-form] label:has(input[name="packing"][value="drums_180kg"])')->check('#f-consent')->click('[data-quote-submit]')->wait(1.5)->assertPresent('[data-quote-success]');
    $number = QuoteRequest::query()->sole()->reference;
    expect($number)->toEndWith('-IRQ-000001-O');
    $page->assertSeeIn('[data-quote-reference]', $number)->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)->screenshot(true, "website-number-{$locale}-mobile");
    $page->resize(320, 640)->wait(0.5)->assertScript('(() => { const number = document.querySelector("[data-quote-reference]"); return document.documentElement.scrollWidth <= innerWidth && number.scrollWidth <= number.clientWidth + 1; })()', true)
        ->screenshot(false, 'number-320');
    $page->resize(1440, 900)->wait(0.5)->screenshot(true, "website-number-{$locale}-desktop");

    $this->actingAs(User::query()->where('name', 'Sarh Admin')->sole());
    visit(route('filament.admin.language', $locale))->assertScript('document.documentElement.lang', $locale);
    $page = visit(WhatsAppSimulator::getUrl())->resize(1440, 900)->wait(1)->fill('#sim-text', __('quote.bot_message_general', ['reference' => $number], $locale))->click('#sim-send')->wait(1.5)
        ->assertSee(__('bot.quote.rows.to', [], $locale).': '.($locale === 'ar' ? 'العقبة' : 'Aqaba'))->assertNoJavaScriptErrors()->screenshot(true, "website-bot-{$locale}-desktop");
    $page->resize(390, 844)->wait(0.5)->screenshot(true, "website-bot-{$locale}-mobile");
})->with(['ar', 'en']);

it('shows how to order, with a video that staff upload', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);
    $this->artisan('storage:link');
    config(['sarh.features.whatsapp_bot' => true, 'sarh.whatsapp.gateway' => 'simulator']);
    demoCatalogue();
    // Where the message leads.
    visit("/{$locale}/products")->assertPresent('main');
    $this->actingAs(User::query()->where('name', 'Sarh Admin')->sole());
    visit(route('filament.admin.language', $locale))->assertScript('document.documentElement.lang', $locale);

    $upload = $locale === 'ar' ? 'ar' : 'en';
    $page = visit(ManageBotSettings::getUrl())->resize(1440, 900)->wait(1)
        ->attach("[id=\"form.guide_videos.{$upload}\"] input[type=file], [wire\\:key*=\"guide_videos.{$upload}\"] input[type=file]", base_path('tests/Support/videos/h264.mp4'))->wait(3)
        ->click('.fi-page button[type=submit]')->wait(2)->assertNoJavaScriptErrors();
    expect(GuideVideos::paths())->toHaveKey($upload);
    $page->screenshot(true, "bot-guides-{$locale}-desktop");
    $page->resize(390, 844)->wait(0.5)->screenshot(true, "bot-guides-{$locale}-mobile");

    $page = visit(WhatsAppSimulator::getUrl())->resize(1440, 900)->wait(1)->fill('#sim-phone', $locale === 'ar' ? '+962790000001' : '+919800000001')->wait(0.8)
        ->fill('#sim-text', 'hi')->click('#sim-send')->wait(1)->click('[data-button="guide.order"]')->wait(2)
        ->assertPresent('#sim-chat video')->assertSee("/{$locale}/products")
        ->assertScript('document.querySelector("#sim-chat video").readyState > 0', true)->assertNoJavaScriptErrors();
    $page->screenshot(true, "guide-{$locale}-desktop");
    $page->resize(390, 844)->wait(0.5)->screenshot(true, "guide-{$locale}-mobile");
    Storage::disk(GuideVideos::DISK)->delete(GuideVideos::paths());
})->with(['ar', 'en']);

it('opens the account page with a code from the chat', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);
    config(['sarh.features.client_portal' => true, 'sarh.features.whatsapp_bot' => true, 'sarh.whatsapp.gateway' => 'simulator', 'sarh.phone_login.channel' => 'chat']);
    botSettings(['bot_phone_e164' => '+9647800000008']);
    QuoteRequest::factory()->create(['phone_e164' => '+9647700000001', 'company' => 'شركة تجريبية']);
    $page = visit("/{$locale}/account")->resize(1440, 900)->wait(1)->fill('#f-phone', '0770 000 0001')->click('[data-account] button[type="submit"]')->wait(1)
        ->assertPresent('a[href^="https://wa.me/9647800000008"]')->assertNoJavaScriptErrors();
    $page->screenshot(true, "sign-in-chat-{$locale}-desktop");
    $page->resize(390, 844)->wait(0.5)->screenshot(true, "sign-in-chat-{$locale}-mobile");
    $code = (string) app(PhoneLogin::class)->codeInChat('+9647700000001');
    $page->fill('#f-code', $code)->click('[data-account] button[type="submit"]')->wait(1.5)->assertPathBeginsWith("/{$locale}/account/")->assertNoJavaScriptErrors();
    $page->screenshot(true, "account-from-bot-{$locale}-mobile");
})->with(['ar', 'en']);

it('sends a driver from the app to the chat for the code', function (string $locale) {
    config(['sarh.features.driver_app' => true, 'sarh.phone_login.channel' => 'chat']);
    botSettings(['bot_phone_e164' => '+9647800000008']);
    auth()->logout();
    $page = visit($locale === 'ar' ? '/driver' : '/driver/en')->resize(390, 844)->wait(1)->fill('#d-phone', '0770 000 0001')->click('[data-send]')->wait(0.8)
        ->assertVisible('[data-chat-code]')->assertVisible('#d-code')->assertNoJavaScriptErrors();
    $page->screenshot(true, "driver-chat-code-{$locale}-mobile");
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

    $page->assertPresent("[data-button=\"trip.unsigned:{$trip->tracking_no}\"]")->screenshot(true, "bot-arrived-{$locale}-mobile");
    $page->attach('#sim-photo', $photo)->wait(2.5);
    expect($trip->refresh()->status)->toBe(ShipmentStatus::Delivered);
    app(PayDriver::class)($trip, '1000.00', PaymentMethod::Cash, now(), Origin::staff(auth()->user()));
    $page = visit(WhatsAppSimulator::getUrl())->resize(390, 844)->wait(1)->assertNoJavaScriptErrors();
    $page->screenshot(true, "bot-paid-{$locale}-mobile");
    $page->resize(1440, 900)->wait(0.5)->screenshot(true, "bot-paid-{$locale}-desktop");

    visit(ManageBotSettings::getUrl())->resize(1440, 900)->wait(1)->assertNoJavaScriptErrors()->screenshot(true, "bot-loads-settings-{$locale}-desktop");
})->with(['ar', 'en']);

it('shows a merchant where the shipment is', function (string $locale) {
    config(['sarh.features.client_portal' => true, 'sarh.features.driver_app' => true]);
    $grade = demoCatalogue();
    $company = Organization::factory()->create(['type' => OrganizationType::Merchant, 'status' => OrganizationStatus::Approved, 'name' => 'شركة تجريبية']);
    $person = User::factory()->create(['email' => null, 'password' => null, 'phone_e164' => '+9647700000001', 'locale' => $locale]);
    $person->forceFill(['phone_verified_at' => now()])->save();
    $company->users()->attach($person);
    $order = Order::factory()->create(['merchant_id' => $company->id, 'product_id' => $grade->id, 'quantity_kg' => 100000]);
    $with = ['order_id' => $order->id, 'product_id' => $grade->id, 'destination_site_id' => $order->destination_site_id];
    $trip = Shipment::factory()->driven(ShipmentStatus::AtLoading)->create([...$with, 'plate' => '90001 · 11X']);
    Shipment::factory()->driven(ShipmentStatus::Assigned)->create([...$with, 'plate' => '90002 · 11X']);
    visit(route('filament.admin.language', $locale))->assertScript('document.documentElement.lang', $locale);

    $page = visit(WhatsAppSimulator::getUrl())->resize(390, 844)->wait(1)->fill('#sim-text', $locale === 'ar' ? 'مرحبا' : 'hello')->click('#sim-send')->wait(1)
        ->click('#sim-chat summary')->assertPresent("[data-button=\"buy.truck:{$trip->tracking_no}\"]");
    $page->screenshot(true, "bot-merchant-{$locale}-mobile");
    $page->click("[data-button=\"buy.truck:{$trip->tracking_no}\"]")->wait(1);

    // The news of the truck comes by itself, and with the delivery the photo of the receipt.
    $staff = Origin::staff(auth()->user());
    giveCertificate($trip);
    app(MoveShipment::class)($trip->refresh(), ShipmentStatus::Arrived, $staff);
    app(SendPaper::class)($trip->refresh(), ShipmentPaperKind::Receipt, UploadedFile::fake()->image('receipt.jpg', 900, 1200), $staff);
    $page = visit(WhatsAppSimulator::getUrl())->resize(390, 844)->wait(1)->click("[data-button=\"buy.receipt:{$trip->tracking_no}\"]")->wait(1.5)
        ->assertScript('[...document.querySelectorAll("#sim-chat img")].length', 1)
        ->assertScript('[...document.querySelectorAll("#sim-chat img")].every((img) => img.complete && img.naturalWidth > 0)', true)->assertNoJavaScriptErrors();
    $page->screenshot(true, "bot-merchant-news-{$locale}-mobile");
    $page->resize(1440, 900)->wait(0.5)->screenshot(true, "bot-merchant-news-{$locale}-desktop");
    visit(ManageBotSettings::getUrl())->resize(1440, 900)->wait(1)->assertNoJavaScriptErrors()->screenshot(true, "bot-merchant-settings-{$locale}-desktop");
})->with(['ar', 'en']);
