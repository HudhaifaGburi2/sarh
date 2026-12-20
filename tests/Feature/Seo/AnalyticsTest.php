<?php

it('loads no analytics while none is configured', function () {
    $this->refreshApplicationWithLocale('ar');

    $this->get('/ar')->assertOk()->assertDontSee('data-website-id', false)->assertDontSee('data-domain=', false);
});

it('loads the configured cookieless analytics on public pages only', function (string $provider, string $tag) {
    $this->refreshApplicationWithLocale('en');
    config(['sarh.analytics' => ['provider' => $provider, 'script' => 'https://stats.example.test/script.js', 'site_id' => 'site-123']]);

    $this->get('/en')->assertOk()->assertSee($tag, false)->assertSee('src="https://stats.example.test/script.js"', false);
    $this->get('/admin/login')->assertOk()->assertDontSee('stats.example.test', false);
})->with([
    'umami' => ['umami', 'data-website-id="site-123"'],
    'plausible' => ['plausible', 'data-domain="site-123"'],
]);

it('marks the five tracked actions in the markup', function () {
    $this->refreshApplicationWithLocale('en');
    demoCatalogue();

    $this->get('/en/products/bitumen/60-70')->assertOk()
        ->assertSee('data-track="quote_open"', false)
        ->assertSee('data-track="whatsapp_open"', false)
        ->assertSee('data-track="lang_switch" data-track-to="ar"', false);
    // spec_download is on the document cards, quote_submit comes from the form (QuoteFormTest).
    expect(file_get_contents(resource_path('views/components/download-card.blade.php')))->toContain('data-track="spec_download"');
});

it('loads the script bundle after the first screen, without duplicate preloads', function () {
    $this->refreshApplicationWithLocale('ar');

    $html = $this->get('/ar')->assertOk()->getContent();

    expect($html)->toMatch('#<script type="module" src="[^"]+/app-[^"]+\.js"[^>]*fetchpriority="low"#')
        ->not->toContain('rel="modulepreload"')
        ->and(substr_count($html, 'rel="preload" as="font"'))->toBe(2);
});
