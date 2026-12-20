<?php

/*
| The content security policy (App\Http\Middleware\SecurityHeaders) blocks nothing the
| site needs: photos, fonts, the script bundle, Livewire, the quote sheet, the lightbox
| and the admin.
*/

/**
 * JavaScript: what the policy blocked on this page, as "directive URL". The observer is
 * buffered, so it also hears what was blocked while the page loaded.
 */
function policyViolations(): string
{
    return '(() => new Promise((resolve) => {
        const seen = [];
        const note = (reports) => seen.push(...reports.map((r) => r.body.effectiveDirective + " " + r.body.blockedURL));
        const observer = new ReportingObserver(note, { types: ["csp-violation"], buffered: true });
        observer.observe();
        setTimeout(() => { note(observer.takeRecords()); observer.disconnect(); resolve(seen); }, 400);
    }))()';
}

it('notices when the policy blocks something', function () {
    $this->refreshApplicationWithLocale('en');
    demoCatalogue();

    $page = visit('/en/contact')->assertNoJavaScriptErrors();
    $page->script('document.body.insertAdjacentHTML("beforeend", "<img src=\"https://example.com/pixel.png\" alt=\"\">")');
    $page->wait(0.5);

    expect($page->script(policyViolations()))->toContain('img-src https://example.com/pixel.png');
});

it('blocks nothing on the public pages, the quote sheet and the lightbox', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);
    demoCatalogue(photos: true);

    foreach (['', 'products', 'products/sulfur', 'products/bitumen/60-70', 'about', 'markets', 'contact', 'quote'] as $path) {
        $page = visit("/{$locale}/{$path}")->resize(1440, 900)->assertNoJavaScriptErrors();
        $page->script(scrollThrough());
        expect($page->script(policyViolations()))->toBe([], "/{$locale}/{$path}");
    }

    $page = visit("/{$locale}/products/bitumen/60-70")->resize(1440, 900)
        ->click('[data-primary-quote]')
        ->wait(1.5)
        ->assertPresent('#quote-sheet[open] [data-quote-form] form');
    expect($page->script(policyViolations()))->toBe([], 'quote sheet');

    $page = visit("/{$locale}/products/bitumen/60-70")->resize(1440, 900)
        ->click('[data-slide]:first-child button')
        ->wait(1.2)
        ->assertPresent('.pswp');
    expect($page->script(policyViolations()))->toBe([], 'lightbox');
})->with(['ar', 'en']);

it('blocks nothing in the admin', function () {
    demoCatalogue();
    $owner = staff('owner');
    $owner->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();

    $page = visit('/admin/login')->assertNoJavaScriptErrors();
    expect($page->script(policyViolations()))->toBe([], 'sign-in');

    test()->actingAs($owner);
    foreach (['/admin', '/admin/products', '/admin/backups', '/admin/quote-requests'] as $path) {
        $page = visit($path)->resize(1440, 900)->wait(1)->assertNoJavaScriptErrors();
        expect($page->script(policyViolations()))->toBe([], $path);
    }
});
