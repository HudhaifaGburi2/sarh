<?php

/*
 * Interaction checks for the step 2 components on the staff component library, plus
 * motion and SPA navigation on the public pages. Screenshots go to tests/Browser/Screenshots.
 */

dataset('locales', ['ar', 'en']);

it('opens a modal with focus inside, closes it with Escape and returns focus', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);
    $this->actingAs(staff('editor'));

    visit("/{$locale}/_components")->resize(1440, 900)
        ->click('#open-demo-modal')
        ->wait(0.5)
        ->assertVisible('dialog[open]')
        ->assertScript('document.activeElement.closest("dialog[open]") !== null', true)
        ->screenshot(false, "modal-{$locale}")
        ->keys('dialog[open]', 'Escape')
        ->wait(0.5)
        ->assertScript('document.querySelector("dialog[open]") === null', true)
        ->assertScript('document.activeElement.id', 'open-demo-modal')
        ->assertNoJavaScriptErrors();
})->with('locales');

it('opens the drawer from the inline start, and as a bottom sheet on mobile', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);
    $this->actingAs(staff('editor'));

    $page = visit("/{$locale}/_components")->resize(1440, 900);
    $page->click('#open-demo-drawer')->wait(0.6)->assertVisible('dialog[open]');
    $start = $locale === 'ar'
        ? 'Math.round(document.querySelector("dialog[open]").getBoundingClientRect().right) === window.innerWidth'
        : 'Math.round(document.querySelector("dialog[open]").getBoundingClientRect().left) === 0';
    $page->assertScript($start, true)
        ->screenshot(false, "drawer-{$locale}-desktop")
        ->click('dialog[open] header [data-close]')
        ->wait(0.5)
        ->assertScript('document.querySelector("dialog[open]") === null', true);

    $mobile = visit("/{$locale}/_components")->resize(390, 844);
    $mobile->click('#open-demo-drawer')->wait(0.6)
        ->assertScript('Math.round(document.querySelector("dialog[open]").getBoundingClientRect().bottom) === window.innerHeight', true)
        ->screenshot(false, "drawer-{$locale}-mobile");
})->with('locales');

it('moves between tabs with the arrow key that follows the reading direction', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);
    $this->actingAs(staff('editor'));
    $next = $locale === 'ar' ? 'ArrowLeft' : 'ArrowRight';

    visit("/{$locale}/_components")->resize(1440, 900)
        ->click('#demo-tabs-light-tab-specs')
        ->keys('#demo-tabs-light-tab-specs', $next)
        ->wait(0.2)
        ->assertAttribute('#demo-tabs-light-tab-packing', 'aria-selected', 'true')
        ->assertScript('document.activeElement.id', 'demo-tabs-light-tab-packing')
        ->assertVisible('#demo-tabs-light-panel-packing')
        ->keys('#demo-tabs-light-tab-packing', 'End')
        ->assertAttribute('#demo-tabs-light-tab-documents', 'aria-selected', 'true');
})->with('locales');

it('announces toasts in a live region and dismisses them', function () {
    $this->refreshApplicationWithLocale('en');
    $this->actingAs(staff('editor'));

    visit('/en/_components')->resize(1440, 900)
        ->click('[data-toast="success"]')
        ->wait(0.4)
        ->assertSee('Request received. Your number is QR-20261220-0007.')
        ->screenshot(false, 'toast-en')
        ->click('[aria-label="Notifications"] button')
        ->wait(0.4)
        ->assertDontSee('Request received.');
});

it('serves AVIF to browsers that support it and fades lazy images in', function () {
    $this->refreshApplicationWithLocale('en');
    $this->actingAs(staff('editor'));

    $page = visit('/en/_components')->resize(1440, 900);
    $page->script('document.querySelector("figure img[loading=lazy]").scrollIntoView()');
    $page->wait(1)
        ->assertScript('(() => { const img = document.querySelector("figure img[loading=lazy]"); return img.complete && img.naturalWidth > 0 && img.currentSrc.endsWith(".avif"); })()', true)
        ->assertScript('document.querySelector("figure img[loading=lazy]").classList.contains("opacity-100")', true);
});

it('reveals the hero, then navigates without a full page load', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);

    $page = visit("/{$locale}")->resize(1440, 900);
    $page->wait(1.5)
        ->assertScript('document.documentElement.classList.contains("motion")', true)
        // The headline rises word by word in CSS (data-intro, ADR 0007) and has settled by now.
        ->assertScript('document.querySelectorAll("h1[data-intro] .intro-word").length > 2', true)
        ->assertScript('getComputedStyle(document.querySelector("h1 .intro-word:last-child")).opacity', '1');

    $page->script('window.__sameDocument = true');
    $page->click("#site-header .nav-link[href$=\"/{$locale}/about\"]")
        ->wait(1.2)
        ->assertScript('location.pathname', "/{$locale}/about")
        ->assertScript('window.__sameDocument === true', true)
        ->assertScript('document.getElementById("page-curtain").dataset.state', 'out')
        ->assertScript('document.documentElement.style.overflow', '')
        ->assertNoJavaScriptErrors();
})->with('locales');

it('renders the component library in both languages', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);
    $this->actingAs(staff('editor'));

    $page = visit("/{$locale}/_components")->resize(1440, 900);
    $page->script(scrollThrough());
    $page->wait(2)->assertNoJavaScriptErrors()->screenshot(true, "components-{$locale}-desktop");

    $mobile = visit("/{$locale}/_components")->resize(390, 844);
    $mobile->script(scrollThrough());
    $mobile->wait(2)->screenshot(true, "components-{$locale}-mobile");
})->with('locales');

it('never scrolls sideways on a 390px phone', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);
    $this->actingAs(staff('editor'));

    foreach (["/{$locale}", "/{$locale}/about", "/{$locale}/_components"] as $path) {
        visit($path)->resize(390, 844)->wait(0.5)
            ->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth', true);
    }
})->with('locales');

it('keeps the WhatsApp button a 56px circle until hovered', function () {
    $this->refreshApplicationWithLocale('ar');

    visit('/ar/about')->resize(1440, 900)
        ->assertScript('Math.round(document.getElementById("whatsapp-fab").getBoundingClientRect().width)', 56)
        ->hover('#whatsapp-fab')
        ->wait(0.6)
        ->assertScript('document.getElementById("whatsapp-fab").getBoundingClientRect().width > 120', true);
});
