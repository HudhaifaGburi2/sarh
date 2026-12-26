<?php

/*
 * The three product cards, from the choice to WhatsApp, and the contacts in the admin (ADR 0025).
 * Screenshots for docs/screenshots/step-30 land in tests/Browser/Screenshots.
 */

use App\Enums\ProductFamily;
use App\Filament\Pages\ManageSalesSettings;
use App\Filament\Resources\Contacts\ContactResource;
use App\Filament\Resources\Pages\PageResource;
use App\Filament\Resources\ProductCategories\ProductCategoryResource;
use App\Models\Contact;
use App\Models\Page;
use App\Models\ProductCategory;
use App\Models\QuoteRequest;
use App\Settings\BotSettings;

function makeCards(): ProductCategory
{
    fakeMediaDisk();
    test()->artisan('sarh:products')->assertSuccessful();

    return ProductCategory::query()->where('family', ProductFamily::Bitumen)->sole();
}

it('takes a client from the card to the bot', function (string $locale, string $device, int $width, int $height) {
    $this->refreshApplicationWithLocale($locale);
    $card = makeCards();
    config(['sarh.features.whatsapp_bot' => true, 'sarh.whatsapp.gateway' => null]);
    app(BotSettings::class)->fill(['bot_phone_e164' => '+9647700000001'])->save();

    $page = visit("/{$locale}/products")->resize($width, $height)
        ->assertNoJavaScriptErrors()
        ->assertScript('document.querySelectorAll("[data-product-card]").length', 2)
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true);
    $page->script(scrollThrough());
    $page->wait(2)->screenshot(true, "product-cards-{$locale}-{$device}");
    $page->script('window.__popup = { document: { title: "", body: {} }, location: { href: "" }, opener: 1, close() {} }; window.open = () => window.__popup;');

    $page->click('[data-product-card="bitumen"] label:has(input[value="vg-30"])')
        ->click('[data-product-card="bitumen"] label:has(input[value="drums_180kg"])')
        ->click('[data-product-card="bitumen"] [data-card-quote]')
        ->wait(2)
        ->assertPresent("#quote-sheet[open] [data-quote-category=\"{$card->id}\"]")
        ->assertScript('document.querySelector("#quote-sheet input[name=choice]:checked").value', 'vg-30')
        ->assertScript('document.querySelector("#quote-sheet input[name=packing]:checked").value', 'drums_180kg')
        ->assertScript('location.pathname', "/{$locale}/products")
        ->screenshot(false, "product-cards-form-{$locale}-{$device}");

    $page->fill('#f-quantity', '500')
        ->click('#f-phoneCountry')->wait(0.5)->fill('[data-country-list][open] [data-country-search]', 'JOR')->keys('[data-country-list][open] [data-country-search]', 'Enter')->wait(0.4)->fill('#f-phone', '0791234567')
        ->fill('#f-name', 'Ahmad Khalid')->fill('#f-company', 'Modern Roads Co.')
        ->assertScript('document.querySelector("#f-country").value', 'JOR')
        ->screenshot(false, "product-cards-contact-{$locale}-{$device}");
    $page->check('#f-consent')->check('#f-offers')->click('[data-quote-submit]')->wait(2)
        ->assertPresent('[data-quote-success]')
        ->assertAttributeContains('[data-quote-whatsapp]', 'href', 'https://wa.me/9647700000001?text=')
        ->assertNoJavaScriptErrors()
        ->screenshot(false, "product-cards-sent-{$locale}-{$device}");

    expect(QuoteRequest::sole())->category_id->toBe($card->id)->packing_key->toBe('drums_180kg')
        ->and(QuoteRequest::sole()->product_snapshot['standard'])->toBe('IS 73')
        ->and(Contact::sole())->phone_e164->toBe('+962791234567')->wants_offers_at->not->toBeNull();
})->with([
    ['ar', 'desktop', 1440, 900], ['en', 'desktop', 1440, 900], ['ar', 'mobile', 390, 844], ['en', 'mobile', 390, 844],
]);

it('opens the optional details when something in them is wrong', function () {
    $this->refreshApplicationWithLocale('en');
    makeCards();

    visit('/en/products')->resize(1440, 900)
        ->click('[data-product-card="sulfur"] [data-card-quote]')->wait(2)
        ->fill('#f-quantity', '500')->click('#quote-sheet label:has(input[value="jumbo_bag_1mt"])')
        ->click('#f-phoneCountry')->wait(0.5)->fill('[data-country-list][open] [data-country-search]', 'JOR')->keys('[data-country-list][open] [data-country-search]', 'Enter')->wait(0.4)->fill('#f-phone', '0791234567')
        ->fill('#f-name', 'Ahmad Khalid')->fill('#f-company', 'Modern Roads Co.')->check('#f-consent')
        ->click('[data-quote-more] summary')->fill('#f-email', 'not an email')->click('[data-quote-more] summary')
        ->click('[data-quote-submit]')->wait(1.5)
        ->assertScript('document.querySelector("[data-quote-more]").open', true)
        ->assertFocused('#f-email');
});

it('shows staff the card and the contacts', function (string $locale) {
    $card = makeCards();
    foreach ([['سارة العلي', 'شركة الجسور', 'JOR'], ['Ravi Kumar', 'Highway Infra', 'IND'], ['Mehmet Demir', 'Yol Yapı', 'TUR']] as $i => [$name, $company, $country]) {
        $contact = Contact::factory()->create(['name' => $name, 'company' => $company, 'country_iso3' => $country, 'wants_offers_at' => $i ? now() : null, 'whatsapp_confirmed_at' => $i < 2 ? now() : null]);
        QuoteRequest::factory()->create(['phone_e164' => $contact->phone_e164, 'category_id' => $card->id, 'product_id' => null]);
    }
    test()->actingAs(tap(staff('admin'), fn ($admin) => $admin->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save()));
    if ($locale === 'en') {
        visit(route('filament.admin.language', 'en'))->assertScript('document.documentElement.lang', 'en');
    }

    visit(ContactResource::getUrl())->resize(1440, 900)->assertNoJavaScriptErrors()->assertSee('Highway Infra')->wait(1)->screenshot(false, "admin-contacts-{$locale}");
    visit(ProductCategoryResource::getUrl('edit', ['record' => $card]))->resize(1440, 900)->assertNoJavaScriptErrors()->wait(1.5)->screenshot(true, "admin-card-{$locale}");
    visit(ManageSalesSettings::getUrl())->resize(1440, 900)->assertNoJavaScriptErrors()->wait(1)->screenshot(false, "admin-what-we-sell-{$locale}");
    visit(PageResource::getUrl('edit', ['record' => Page::query()->where('slug', 'products')->sole()]).'?tab=gallery::tab')->resize(1440, 900)->assertNoJavaScriptErrors()->wait(1.5)->screenshot(false, "admin-site-photos-{$locale}");
})->with(['ar', 'en']);

it('swipes the photos of a card and opens them full screen', function (string $locale, string $next) {
    $this->refreshApplicationWithLocale($locale);
    makeCards();

    // Tall enough for the whole card: to picture a taller one, Playwright stretches the window, and the photos start over.
    $page = visit("/{$locale}/products")->resize(1440, 1200)->assertNoJavaScriptErrors();
    $card = '[data-product-card="sulfur"]';
    $page->click("{$card} [data-card-next]")->wait(1)
        ->assertScript("document.querySelector('{$card} [data-card-counter] [x-text]').textContent", '2')
        ->screenshotElement($card, "product-gallery-{$locale}-desktop");
    $page->keys("{$card} [data-slide]:nth-child(2) button", $next)->wait(1)
        ->assertScript("document.querySelector('{$card} [data-card-counter] [x-text]').textContent", '3');
    $page->click("{$card} [data-slide]:nth-child(3) button")->wait(2)
        ->assertPresent('.pswp--open .pswp__caption-quote')
        ->screenshot(false, "product-lightbox-{$locale}-desktop");
    $page->click('.pswp__button--close')->wait(1)->assertScript('location.pathname', "/{$locale}/products");

    $page->script("document.querySelector('[data-photo-rail]').scrollIntoView()");
    $page->wait(1)->screenshot(false, "product-sites-{$locale}-desktop");
    $page->script("[...document.querySelectorAll('[data-photo-rail]')].at(-1).scrollIntoView()");
    $page->wait(1)->screenshot(false, "product-tests-{$locale}-desktop");

    // The photos of our sites below: full screen without the button of one product.
    $page->script("document.querySelector('[data-photo-rail]').scrollIntoView()");
    $page->wait(1)->click('[data-photo-rail]:not([data-photo-rail] ~ *) [data-slide]:first-child button')->wait(2)
        ->assertPresent('.pswp--open .pswp__caption-title')->assertMissing('.pswp__caption-quote')->assertNoJavaScriptErrors();
})->with([['ar', 'ArrowLeft'], ['en', 'ArrowRight']]);
