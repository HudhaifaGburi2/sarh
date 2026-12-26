<?php

/*
 * Signing in and registering on the website (ADR 0031): Google first, a phone number, then the short form of each kind of
 * account, and what staff see. Screenshots for docs/screenshots/step-35 land in tests/Browser/Screenshots. All invented.
 */

use App\Enums\OrganizationStatus;
use App\Enums\OrganizationType;
use App\Enums\Source;
use App\Filament\Pages\WhatsAppSimulator;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Organizations\OrganizationResource;
use App\Models\LinkedIdentity;
use App\Models\Organization;
use App\Models\Product;
use App\Models\Site;
use App\Models\User;
use App\Partners\RegisterCompany;

function openRegistration(?string $locale = null): void
{
    $locale === null || test()->refreshApplicationWithLocale($locale);
    openPhoneLogin();
    config(['services.google.client_id' => 'test-id', 'services.google.client_secret' => 'test-secret']);
    demoCatalogue();
}

function personWithNumber(string $phone = '+9647701110001'): User
{
    $user = User::factory()->create(['name' => 'أحمد التجريبي', 'email' => null, 'password' => null, 'phone_e164' => $phone]);
    $user->forceFill(['phone_verified_at' => now()])->save();

    return $user;
}

function aRegisteredFactory(): Organization
{
    return app(RegisterCompany::class)(personWithNumber(), OrganizationType::Manufacturer, [
        'name' => 'مصنع نينوى التجريبي', 'person' => 'أحمد التجريبي', 'supplies' => [Product::query()->where('slug', '60-70')->firstOrFail()->category_id], 'governorate' => 'nineveh', 'city' => 'القيارة',
        'latitude' => 35.8, 'longitude' => 43.29, 'trucks_per_day' => 20, 'bodies' => ['tank'], 'hours' => 'من 8 صباحاً إلى 4 عصراً',
    ], Source::Company);
}

/** For a whole-page picture: the header stands where the page is scrolled to. */
const TOP = 'document.activeElement.blur(); window.scrollTo(0, 0);';
const NO_SCROLL = 'document.documentElement.scrollWidth <= window.innerWidth';

it('signs in and registers on every width', function (string $locale) {
    openRegistration($locale);
    foreach ([[320, 640], [390, 844], [820, 1180], [1440, 900]] as [$wide, $high]) {
        $page = visit("/{$locale}/account")->resize($wide, $high)->assertVisible('[data-sso="google"]')->assertVisible('[data-register]')->assertScript(NO_SCROLL)->assertNoJavaScriptErrors();
        $page->screenshot(true, "sign-in-{$locale}-{$wide}");
        $page = visit("/{$locale}/account/register?as=factory")->resize($wide, $high)->assertVisible('#f-kind')->assertScript(NO_SCROLL)->assertNoJavaScriptErrors();
        $page->screenshot(true, "register-{$locale}-{$wide}");
    }
})->with(['ar', 'en']);

it('asks for a phone number after Google', function (string $locale) {
    openRegistration($locale);
    $user = User::factory()->create(['email' => null, 'password' => null]);
    LinkedIdentity::query()->create(['user_id' => $user->id, 'provider' => 'google', 'subject' => 'g-1']);
    $this->actingAs($user);
    foreach ([390, 1440] as $wide) {
        visit("/{$locale}/account/phone")->resize($wide, 900)->assertVisible('[data-give-phone]')->assertScript(NO_SCROLL)->screenshot(true, "phone-{$locale}-{$wide}");
    }
})->with(['ar', 'en']);

it('fills in the form of a factory, goes to a mistake, and shows what was sent', function (string $locale, int $wide) {
    openRegistration($locale);
    $this->actingAs(personWithNumber());
    $page = visit("/{$locale}/account/register?as=factory")->resize($wide, 900)->assertVisible('[data-register-form] form')->assertScript(NO_SCROLL);
    $page->screenshot(true, "factory-form-{$locale}-{$wide}");

    $page->click('[data-register-form] button[type=submit]')->assertPresent('[aria-invalid="true"]')->wait(0.5)->assertScript('document.activeElement.name', 'name');
    $page = visit("/{$locale}/account/register?as=factory")->resize($wide, 900)->assertVisible('#f-name');
    $page->type('#f-name', $locale === 'ar' ? 'مصنع نينوى التجريبي' : 'Example Nineveh Factory')->type('#f-person', $locale === 'ar' ? 'أحمد التجريبي' : 'Example Person')
        ->click('label:first-child > input[name="supplies[]"]')->select('#f-governorate', 'nineveh')->type('#f-mapLink', 'https://www.google.com/maps/@35.8123,43.2911,15z')->click('[data-more] summary')->assertPresent('[data-pinned]')
        ->type('#f-trucksPerDay', '20')->click('label:first-child > input[name="bodies[]"]')->check('#f-consent')
        ->assertNotPresent('[aria-invalid="true"]');
    $page->script(TOP);
    $page->screenshot(true, "factory-filled-{$locale}-{$wide}");
    $page->click('[data-register-form] button[type=submit]')->assertVisible('[data-waiting]')->wait(0.5)->assertScript('window.scrollY', 0)->assertScript(NO_SCROLL)->screenshot(true, "waiting-{$locale}-{$wide}");
    expect(Organization::query()->sole())->type->toBe(OrganizationType::Manufacturer)->status->toBe(OrganizationStatus::Pending)->and(Organization::query()->sole()->sites()->sole()->latitude)->not->toBeNull();
})->with([['ar', 390], ['ar', 1440], ['en', 390], ['en', 1440]]);

it('lets staff approve a factory and find it by product in an order', function (string $locale) {
    openRegistration();
    $factory = aRegisteredFactory();
    $admin = staff('admin');
    $admin->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP', 'name' => 'Sarh Admin'])->save();
    $this->actingAs($admin);
    if ($locale === 'en') {
        // visit() is lazy: the assertion makes the browser actually open the page.
        visit(route('filament.admin.language', 'en'))->assertScript('document.documentElement.lang', 'en');
    }
    foreach ([390, 1440] as $wide) {
        visit(OrganizationResource::getUrl('view', ['record' => $factory]))->resize($wide, 900)->wait(1)->assertSee('مصنع نينوى التجريبي')->screenshot(true, "admin-company-{$locale}-{$wide}");
    }
    $factory->update(['status' => OrganizationStatus::Approved]);
    Site::factory()->create(['type' => 'manufacturer', 'name' => 'مصنع آخر تجريبي', 'city' => 'البصرة']);
    $page = visit(OrderResource::getUrl('create'))->resize(1440, 900)->wait(1);
    // The product first; then the factories that supply it stand before the others.
    $page->click('.fi-fo-field:has(label[for*="product_id"]) .fi-select-input-btn')->wait(0.5)->type('.fi-fo-field:has(label[for*="product_id"]) .fi-select-input-search-ctn input', '60/70')->wait(1)
        ->click('.fi-fo-field:has(label[for*="product_id"]) [role="option"]')->wait(1.5)
        ->click('.fi-fo-field:has(label[for*="loading_site_id"]) .fi-select-input-btn')->wait(0.8)
        ->assertSee(__('register.admin.these', locale: $locale))->assertNoJavaScriptErrors()->screenshot(true, "admin-order-{$locale}-1440");
})->with(['ar', 'en']);

it('registers a factory in the bot', function () {
    openRegistration();
    config(['sarh.features.whatsapp_bot' => true, 'sarh.whatsapp.gateway' => 'simulator']);
    $admin = staff('admin');
    $admin->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP', 'name' => 'Sarh Admin'])->save();
    $this->actingAs($admin);
    $page = visit(WhatsAppSimulator::getUrl())->resize(390, 844)->wait(1);
    $say = fn (string $text) => $page->fill('#sim-text', $text)->click('#sim-send')->wait(1);
    $bitumen = '[data-button="fac.supply:'.Product::query()->where('slug', '60-70')->firstOrFail()->category_id.'"]';
    $say('مصنع');
    $say('مصنع نينوى التجريبي')->assertPresent('[data-button^="fac.supply"]');
    $page->screenshot(true, 'bot-factory-supplies-ar-390');
    $page->click('#sim-chat [data-from="bot"]:last-of-type summary')->click($bitumen)->wait(1)->click('#sim-chat [data-from="bot"]:last-of-type summary')->click('[data-button="fac.done"]')->wait(1);
    $say('الموصل')->click('[data-button="fac.later"]')->wait(1);
    $say('أحمد التجريبي')->assertPresent('[data-button="fac.send"]');
    $page->screenshot(true, 'bot-factory-check-ar-390');
    $page->click('[data-button="fac.send"]')->wait(1)->screenshot(true, 'bot-factory-sent-ar-390');
    expect(Organization::query()->sole()->status)->toBe(OrganizationStatus::Pending);
});
