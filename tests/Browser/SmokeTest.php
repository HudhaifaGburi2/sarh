<?php

/*
 * Browser smoke tests (Playwright through pestphp/pest-plugin-browser).
 * Run: npm run build && ./vendor/bin/pest --group=browser
 * Needs `npx playwright install chromium` once. Screenshots land in tests/Browser/Screenshots.
 */

dataset('locales', ['ar', 'en']);

// The home page and footer list the categories from the catalogue.
beforeEach(fn () => demoCatalogue());

it('renders the home page without JavaScript errors', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);

    $desktop = visit("/{$locale}")->resize(1440, 900)
        ->assertNoJavaScriptErrors()
        ->assertScript('document.documentElement.dir', $locale === 'ar' ? 'rtl' : 'ltr')
        ->assertAttribute('#site-header', 'data-solid', 'false');
    $desktop->script(scrollThrough());
    $desktop->wait(2)->screenshot(true, "home-{$locale}-desktop");

    $mobile = visit("/{$locale}")->resize(390, 844)->assertNoJavaScriptErrors();
    $mobile->script(scrollThrough());
    $mobile->wait(2)->screenshot(true, "home-{$locale}-mobile");
})->with('locales');

it('turns the header solid after scrolling', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);

    $page = visit("/{$locale}")->resize(1440, 900);
    $page->script('window.scrollTo(0, 400)');

    $page->wait(0.4)
        ->assertAttribute('#site-header', 'data-solid', 'true')
        ->assertAttribute('#site-header [data-compact]', 'data-compact', 'true');
})->with('locales');

it('links Products straight to the catalogue, without a dropdown', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);

    $link = "#site-header nav a.nav-link[href$=\"/{$locale}/products\"]";

    visit("/{$locale}")->resize(1440, 900)
        ->assertMissing('#mega-products')
        ->assertScript("document.querySelector('{$link}') === document.querySelector('#site-header nav .nav-link')", true)
        ->click($link)
        ->wait(1)
        ->assertScript('location.pathname', "/{$locale}/products")
        ->assertAttribute($link, 'aria-current', 'page')
        ->assertNoJavaScriptErrors();
})->with('locales');

it('opens the mobile menu and closes it with Escape', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);

    visit("/{$locale}")->resize(390, 844)
        ->click('[aria-controls="mobile-menu"]')
        ->wait(0.8)
        ->assertVisible('#mobile-menu')
        // The WhatsApp button steps aside: it covered the menu's own buttons.
        ->assertScript('getComputedStyle(document.getElementById("whatsapp-fab")).pointerEvents', 'none')
        ->screenshot(false, "mobile-menu-{$locale}")
        ->keys('#mobile-menu', 'Escape')
        ->wait(0.5)
        ->assertMissing('#mobile-menu')
        ->assertNoJavaScriptErrors();
})->with('locales');

it('renders an inner page with the footer', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);

    $desktop = visit("/{$locale}/about")->resize(1440, 900)
        ->assertNoJavaScriptErrors()
        ->assertSee(__('site.footer.rights', [], $locale));
    $desktop->script(scrollThrough());
    $desktop->wait(1)->screenshot(true, "about-{$locale}-desktop");

    $mobile = visit("/{$locale}/about")->resize(390, 844);
    $mobile->script(scrollThrough());
    $mobile->wait(1)->screenshot(true, "about-{$locale}-mobile");
})->with('locales');

it('renders the component library for staff', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);
    $this->actingAs(staff('editor'));

    // Full-page screenshots of the library come from ComponentsTest.
    visit("/{$locale}/_components")->resize(1440, 900)
        ->assertNoJavaScriptErrors()
        ->assertVisible('#open-demo-modal');
})->with('locales');
