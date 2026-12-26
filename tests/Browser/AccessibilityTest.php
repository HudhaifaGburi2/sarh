<?php

/*
| WCAG 2.2 AA checks in a real browser: axe-core on every kind of public page and on the
| open menu, quote sheet and lightbox; the keyboard path in and out of them; touch target
| sizes; and the analytics events fired by the tracked actions.
*/

const SHEET_OPEN = '#quote-sheet[open] [data-quote-form] form';

/**
 * JavaScript: show every reveal at once (the reduced-motion layout). axe scrolls each
 * element into view and would otherwise measure a card halfway through its fade-in.
 */
function settleReveals(): string
{
    return 'document.head.insertAdjacentHTML("beforeend", "<style>*, *::before, *::after { transition: none !important; animation: none !important; }</style>"); document.documentElement.classList.remove("motion")';
}

/**
 * JavaScript: lays out the sections below the screen too. A transition in a section the browser
 * skips (content-visibility) stands still, so on a slow machine axe could read a link there in
 * the blue it had before the stylesheet arrived.
 */
function showEverySection(): string
{
    return 'document.head.insertAdjacentHTML("beforeend", "<style>[data-section] { content-visibility: visible !important; }</style>")';
}

/** JavaScript: the visible controls smaller than 44 × 44 CSS pixels (buttons and button-like links). */
function smallTargets(): string
{
    return '(() => [...document.querySelectorAll("button, a.group\\\\/btn, [role=button], #site-header a, footer a, [data-track]")]
        .filter((el) => { const r = el.getBoundingClientRect(); return r.width > 0 && r.height > 0 && getComputedStyle(el).visibility !== "hidden" && !el.closest("[inert], [hidden], .sr-only, .skip-link"); })
        .filter((el) => { const r = el.getBoundingClientRect(); return r.width < 44 || r.height < 44; })
        .map((el) => (el.id || el.className.toString().slice(0, 40)) + " " + Math.round(el.getBoundingClientRect().width) + "x" + Math.round(el.getBoundingClientRect().height)))()';
}

it('has no serious accessibility issues on the public pages', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);
    demoCatalogue(photos: true);

    foreach (['', 'products', 'products/sulfur', 'products/bitumen/60-70', 'about', 'markets', 'contact', 'quote'] as $path) {
        $page = visit("/{$locale}/{$path}")->resize(1440, 900)->assertNoJavaScriptErrors();
        $page->script(settleReveals());
        // 2: critical, serious and moderate (axe's impact levels).
        $page->assertNoAccessibilityIssues(2);
    }
})->with(['ar', 'en']);

it('has no serious accessibility issues in the open menu, quote sheet and lightbox', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);
    $grade = demoCatalogue(photos: true);

    $page = visit("/{$locale}/products/bitumen/60-70")->resize(390, 844);
    $page->script(showEverySection());
    $page->click('[aria-controls="mobile-menu"]')
        ->wait(0.6)
        ->assertNoAccessibilityIssues(2);

    $page = visit("/{$locale}/products/bitumen/60-70")->resize(1440, 900);
    $page->script(showEverySection());
    $page->click('[data-primary-quote]')
        ->wait(1.5)
        ->assertPresent(SHEET_OPEN)
        ->assertNoAccessibilityIssues(2);

    $page = visit("/{$locale}/products/bitumen/60-70")->resize(1440, 900);
    $page->script(showEverySection());
    $page->click('[data-slide]:first-child button')
        ->wait(1.2)
        ->assertAttribute('.pswp', 'aria-label', __('catalogue.lightbox.dialog', ['name' => $grade->getTranslation('name', $locale)], $locale))
        ->assertNoAccessibilityIssues(2);
})->with(['ar', 'en']);

it('starts with a skip link and shows a 3px amber focus ring', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);
    demoCatalogue();

    $page = visit("/{$locale}/products")->resize(1440, 900);
    // The skip link is the first thing Tab reaches.
    $page->assertScript('[...document.querySelectorAll("a[href], button, input, select, textarea, [tabindex]:not([tabindex=\'-1\'])")].find((el) => !el.closest("[inert], [hidden], dialog:not([open])"))?.classList.contains("skip-link")', true)
        ->script('document.querySelector(".skip-link").focus()');
    $page->assertScript('document.activeElement.classList.contains("skip-link")', true)
        ->assertScript('getComputedStyle(document.activeElement).outlineWidth', '3px')
        ->assertScript('getComputedStyle(document.activeElement).outlineColor', 'rgb(217, 147, 43)')
        ->keys('.skip-link', 'Enter')
        ->wait(0.3)
        ->assertScript('document.activeElement.id', 'main');
})->with(['ar', 'en']);

it('returns focus to what opened the lightbox and the quote sheet', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);
    demoCatalogue(photos: true);

    visit("/{$locale}/products/bitumen/60-70")->resize(1440, 900)
        ->click('[data-slide]:first-child button')
        ->wait(1.2)
        ->assertScript('document.activeElement.closest(".pswp") !== null', true)
        ->keys('.pswp', 'Escape')
        ->wait(0.8)
        ->assertScript('document.activeElement.matches("[data-slide]:first-child button")', true);

    visit("/{$locale}/products/bitumen/60-70")->resize(1440, 900)
        ->click('[data-primary-quote]')
        ->wait(1.5)
        ->assertPresent(SHEET_OPEN)
        ->assertScript('document.activeElement.closest("#quote-sheet") !== null', true)
        ->keys('#quote-sheet', 'Escape')
        ->wait(0.6)
        ->assertScript('document.activeElement.matches("[data-primary-quote]")', true);
})->with(['ar', 'en']);

it('keeps every button and link control at least 44px on a phone', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);
    demoCatalogue(photos: true);

    foreach (['', 'products/bitumen', 'products/bitumen/60-70', 'contact'] as $path) {
        visit("/{$locale}/{$path}")->resize(390, 844)
            ->assertScript(smallTargets(), []);
    }
})->with(['ar', 'en']);

it('sends the tracked actions to analytics', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);
    demoCatalogue();

    $page = visit("/{$locale}/products/bitumen/60-70")->resize(1440, 900);
    // Record the events; keep the language link from leaving the page.
    $page->script('window.__events = []; document.addEventListener("sarh:track", (e) => window.__events.push(e.detail)); window.addEventListener("click", (e) => { if (e.target.closest("[data-track=lang_switch]")) e.preventDefault(); }, true);');

    $other = $locale === 'ar' ? 'en' : 'ar';
    $page->click('#site-header [data-track="lang_switch"]:visible')
        ->assertScript('JSON.stringify(window.__events[0])', json_encode(['name' => 'lang_switch', 'props' => ['to' => $other]]))
        ->click('[data-primary-quote]')
        ->wait(1.5)
        ->assertPresent(SHEET_OPEN)
        ->assertScript('window.__events[1].name', 'quote_open');
})->with(['ar', 'en']);

it('shows the hero heading without waiting for the script bundle', function () {
    $this->refreshApplicationWithLocale('ar');
    demoCatalogue();

    // The intro is CSS (data-intro), not a motion.js reveal: it starts with the first paint.
    $page = visit('/ar')->resize(1440, 900);
    $page->assertScript('getComputedStyle(document.querySelector("h1 .intro-word")).animationName', 'intro-rise')
        ->wait(2)
        ->assertScript('getComputedStyle(document.querySelector("h1 .intro-word:last-child")).opacity', '1');
});
