<?php

/*
 * The public site on phones and tablets (step 31, ADR 0026). Screenshots for docs/screenshots/step-31
 * land in tests/Browser/Screenshots.
 */

const HAND_SIZES = ['small' => [320, 568], 'mobile' => [390, 844], 'tablet' => [820, 1180], 'sideways' => [844, 390]];

const BAR_HIDDEN = 'getComputedStyle(document.querySelector("[data-thumb-bar]")).visibility === "hidden"';

it('never slides sideways, on any page and any size held in the hand', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);
    demoCatalogue(photos: true);

    foreach (['', '/products', '/products/bitumen', '/products/bitumen/60-70', '/quote', '/quality', '/logistics', '/markets', '/contact'] as $path) {
        $page = visit("/{$locale}{$path}");
        foreach (HAND_SIZES as [$width, $height]) {
            $page->resize($width, $height)->wait(0.2)
                // clientWidth, not innerWidth: a phone widens its window to whatever sticks out.
                ->assertScript("document.documentElement.scrollWidth <= {$width}", true);
        }
        $page->assertNoJavaScriptErrors();
    }
})->with(['ar', 'en']);

it('keeps form fields at 16px or more, so iPhones do not zoom in', function () {
    $this->refreshApplicationWithLocale('ar');
    demoCatalogue();
    $smallest = 'Math.min(...[...document.querySelectorAll("main input:not([type=checkbox],[type=radio],[type=hidden],[tabindex=\"-1\"]), main select, main textarea")].map((e) => parseFloat(getComputedStyle(e).fontSize)))';

    foreach (['/ar/quote', '/ar/products/bitumen'] as $path) {
        visit($path)->resize(390, 844)->wait(0.3)->assertScript("{$smallest} >= 16", true);
    }
});

it('opens with the sunrise on phones and tablets, with both buttons on the first screen', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);
    demoCatalogue(photos: true);

    foreach (['mobile' => [390, 844], 'tablet' => [820, 1180]] as $device => [$width, $height]) {
        $page = visit("/{$locale}")->resize($width, $height)->wait(3)
            ->assertVisible('.sunrise')
            ->assertScript('document.querySelector("[data-hero] [data-page-actions]").getBoundingClientRect().bottom < innerHeight', true)
            ->screenshot(false, "hand-hero-{$locale}-{$device}");
        $page->script(scrollThrough());
        $page->wait(2)->screenshot(true, "hand-home-{$locale}-{$device}");
    }

    visit("/{$locale}")->resize(1440, 900)->assertMissing('.sunrise')->assertMissing('[data-thumb-bar]');
})->with(['ar', 'en']);

it('brings the thumb bar once the buttons of the hero are gone, and takes it away for the menu', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);
    demoCatalogue(photos: true);

    $page = visit("/{$locale}")->resize(390, 844)->wait(0.6)->assertScript(BAR_HIDDEN, true);
    $page->script('window.scrollTo(0, 1500)');
    $page->wait(0.8)->assertScript(BAR_HIDDEN, false)
        ->assertScript('getComputedStyle(document.getElementById("whatsapp-fab")).display', 'none')
        ->screenshot(false, "hand-bar-{$locale}-mobile")
        ->click('[aria-controls="mobile-menu"]')
        ->wait(0.8)
        ->assertScript(BAR_HIDDEN, true)
        ->assertNoJavaScriptErrors();
})->with(['ar', 'en']);

it('opens the request form from the thumb bar', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);
    demoCatalogue();

    visit("/{$locale}/quality")->resize(390, 664)->wait(0.5)
        ->click('[data-thumb-bar] a[href$="/quote"]')
        ->wait(1.5)
        ->assertVisible('#quote-sheet #f-phone')
        // A short screen gets the sheet in full at once: at 60% hardly a field would show.
        ->assertScript('Math.round(document.getElementById("quote-sheet").getBoundingClientRect().height / innerHeight * 100)', 95)
        ->assertScript(BAR_HIDDEN, true)
        ->assertNoJavaScriptErrors();
})->with(['ar', 'en']);

it('leaves the page its own quotation button: no thumb bar on the cards, a grade and the form', function () {
    $this->refreshApplicationWithLocale('ar');
    demoCatalogue();

    foreach (['/ar/products', '/ar/products/bitumen/60-70', '/ar/quote'] as $path) {
        visit($path)->resize(390, 844)->assertNotPresent('[data-thumb-bar]');
    }
});

it('switches the language from the header, without opening the menu', function () {
    $this->refreshApplicationWithLocale('ar');

    visit('/ar/quality')->resize(390, 844)
        ->click('#site-header a[hreflang="en"]:not(#mobile-menu a):not(.lg\\:flex a)')
        ->wait(1)
        ->assertScript('location.pathname', '/en/quality');
});

it('shows every link of the menu on a phone held sideways', function () {
    $this->refreshApplicationWithLocale('ar');

    visit('/ar')->resize(844, 390)
        ->click('[aria-controls="mobile-menu"]')
        ->wait(0.8)
        ->assertScript('[...document.querySelectorAll("#mobile-menu li a")].every((a) => a.getBoundingClientRect().bottom <= innerHeight)', true)
        ->screenshot(false, 'hand-menu-ar-sideways');
});

it('takes pictures of the products and a grade for the delivery notes', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);
    demoCatalogue(photos: true);

    foreach (['mobile' => [390, 844], 'tablet' => [820, 1180]] as $device => [$width, $height]) {
        foreach (['products' => '/products', 'grade' => '/products/bitumen/60-70'] as $name => $path) {
            $page = visit("/{$locale}{$path}")->resize($width, $height)->assertNoJavaScriptErrors();
            $page->script(scrollThrough());
            $page->wait(2)->screenshot(true, "hand-{$name}-{$locale}-{$device}");
        }
    }
})->with(['ar', 'en']);
