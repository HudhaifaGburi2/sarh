<?php

/*
 * The one phone field of the website (x-phone-input): the list of countries, and what reaches the form.
 * Screenshots for docs/screenshots/step-36 land in tests/Browser/Screenshots.
 */

use App\Models\QuoteRequest;

const COUNTRY_BUTTON = 'document.querySelector("#f-phoneCountry").innerText.trim()';
const SHOWN = '[...document.querySelectorAll("[data-country-list][open] [data-country]")].map((row) => row.dataset.country).join()';

it('finds a country by name or code and sends its number', function (string $locale, string $name, string $device, int $width, int $height) {
    $this->refreshApplicationWithLocale($locale);
    demoCatalogue();

    $page = visit("/{$locale}/products")->resize($width, $height)->assertNoJavaScriptErrors();
    $page->script('window.__popup = { document: { title: "", body: {} }, location: { href: "" }, opener: 1, close() {} }; window.open = () => window.__popup; document.querySelector("header a[href*=\"/quote\"], a[href*=\"/quote\"]").click()');
    $page->wait(2)->assertPresent('#quote-sheet[open] #f-phoneCountry')->click('#f-phoneCountry')->wait(0.8)
        ->assertPresent('[data-country-list][open] [data-country="IRQ"]')
        ->assertScript('document.querySelector("[data-country-list][open]").scrollWidth <= innerWidth', true)
        ->assertScript('[...document.querySelectorAll("[data-country-list][open] [data-country] img")].slice(0, 8).every((flag) => flag.naturalWidth > 0)', true)
        ->screenshot(false, "phone-countries-{$locale}-{$device}");

    // Part of a name in either language, a code, a code in Arabic digits, and nothing.
    foreach (['عراق' => 'IRQ', 'jord' => 'JOR', 'الإمارات' => 'ARE', '+962' => 'JOR', '٩٦٥' => 'KWT', 'UK' => 'GBR'] as $typed => $country) {
        $page->fill('[data-country-list][open] [data-country-search]', (string) $typed)->wait(0.2);
        expect(explode(',', (string) $page->script(SHOWN))[0])->toBe($country);
    }
    $page->fill('[data-country-list][open] [data-country-search]', 'xyz')->wait(0.2)->assertVisible('[data-country-list][open] [data-country-none]');
    $page->fill('[data-country-list][open] [data-country-search]', $name)->wait(0.4)->screenshot(false, "phone-search-{$locale}-{$device}");

    // Enter takes the first; the form behind stays open, and the country of the company follows.
    $page->keys('[data-country-list][open] [data-country-search]', 'Enter')->wait(0.6)
        ->assertMissing('[data-country-list][open]')->assertPresent('#quote-sheet[open]')
        ->assertScript(COUNTRY_BUTTON, '+962')->assertFocused('#f-phone')
        ->fill('#f-phone', '0791234567')->screenshot(false, "phone-chosen-{$locale}-{$device}");

    $page->fill('#f-name', 'Ahmad Khalid')->fill('#f-company', 'Modern Roads Co.')->fill('#f-quantity', '500')
        ->click('#quote-sheet label:has(input[value="drums_180kg"])')->check('#f-consent')->click('[data-quote-submit]')->wait(2)
        ->assertPresent('[data-quote-success]')->assertNoJavaScriptErrors();
    expect(QuoteRequest::sole())->phone_e164->toBe('+962791234567');
})->with([
    ['ar', 'الأردن', 'desktop', 1440, 900], ['en', 'Jordan', 'desktop', 1440, 900],
    ['ar', 'الأردن', 'mobile', 390, 844], ['en', 'Jordan', 'mobile', 390, 844],
    ['ar', 'الأردن', 'narrow', 320, 568], ['ar', 'الأردن', 'tablet', 820, 1180],
]);

it('reads the country from a whole number, and leaves the list with Escape', function () {
    $this->refreshApplicationWithLocale('en');
    demoCatalogue();

    $page = visit('/en/quote')->resize(390, 844)->wait(1);
    $page->fill('#f-phone', '+90 532 123 45 67')->click('#f-name')->wait(0.4)
        ->assertScript(COUNTRY_BUTTON, '+90')->assertValue('#f-phone', '5321234567')->assertValue('#f-country', 'TUR');
    // What a browser fills in by itself comes as one change without typing.
    $page->script('const field = document.querySelector("#f-phone"); field.value = "0044 7911 123456"; field.dispatchEvent(new Event("input", { bubbles: true }))');
    $page->wait(0.4)->assertScript(COUNTRY_BUTTON, '+44')->assertValue('#f-phone', '7911123456')->assertNoAccessibilityIssues(2);

    $page->click('#f-phoneCountry')->wait(0.6)->assertNoAccessibilityIssues(2)
        ->keys('[data-country-list][open] [data-country-search]', 'Escape')->wait(0.5)
        ->assertMissing('[data-country-list][open]')->assertScript(COUNTRY_BUTTON, '+44')->assertNoJavaScriptErrors();
});

it('signs in with the same field, for Iraq unless another country is chosen', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);
    config(['sarh.features.client_portal' => true, 'sarh.features.whatsapp_bot' => true, 'sarh.whatsapp.gateway' => 'simulator', 'sarh.phone_login.channel' => 'chat']);
    botSettings(['bot_phone_e164' => '+9647800000008']);

    $page = visit("/{$locale}/account")->resize(320, 568)->wait(1)
        ->assertScript(COUNTRY_BUTTON, '+964')
        ->assertScript('document.documentElement.scrollWidth <= innerWidth', true)
        ->screenshot(true, "phone-sign-in-{$locale}-mobile");
    $page->fill('#f-phone', '٠٧٧٠ ٠٠٠ ٠٠٠١')->click('[data-account] button[type="submit"]')->wait(1.2)->assertSee('+964')->assertSee('0001');

    $page = visit("/{$locale}/account")->resize(390, 844)->wait(1)->click('#f-phoneCountry')->wait(0.6)->click('#f-phone-option-1')->wait(0.5)
        ->fill('#f-phone', '0791234567')->click('[data-account] button[type="submit"]')->wait(1.2)
        ->assertSee('+962')->assertSee('4567')->assertNoJavaScriptErrors();
})->with(['ar', 'en']);
