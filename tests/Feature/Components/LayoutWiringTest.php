<?php

use App\Settings\SalesSettings;

beforeEach(fn () => $this->refreshApplicationWithLocale('en'));

it('turns motion on only when the visitor allows it', function () {
    $this->get('/en')
        ->assertOk()
        ->assertSee("matchMedia('(prefers-reduced-motion: reduce)')", false)
        // The opening's headline rises word by word in CSS, without waiting for the script.
        ->assertSee('data-intro', false)
        ->assertSee('class="intro-word" style="--i: 0"', false)
        // Scrolling and page changes are the browser's own (ADR 0002): no parallax, no curtain.
        ->assertDontSee('data-parallax', false)
        ->assertDontSee('page-curtain', false);
});

it('uses SPA navigation for internal links but reloads for the language switch', function () {
    $html = $this->get('/en/about')->assertOk()->getContent();

    expect($html)->toContain('wire:navigate.hover href="'.url('/en/quality').'"');
    preg_match('#<a href="[^"]*/ar/about"[^>]*hreflang="ar"[^>]*>#', $html, $switch);
    expect($switch[0] ?? '')->not->toContain('wire:navigate');
});

it('shows the WhatsApp button, linking to contact until a number is set', function () {
    SalesSettings::fake(['whatsapp_number_e164' => null]);

    $this->get('/en/about')
        ->assertSee('aria-label="Chat with sales on WhatsApp"', false)
        ->assertSee('href="'.url('/en/contact').'"  data-track="whatsapp_open"', false);
});

it('prefills WhatsApp with the current page', function () {
    SalesSettings::fake(['whatsapp_number_e164' => '+9647700000000']);
    $text = rawurlencode('Hello, I have a question about this page: '.url('/en/about'));

    $this->get('/en/about')->assertSee('href="https://wa.me/9647700000000?text='.$text.'"', false);
});

it('shows a flashed toast on the next page', function () {
    $this->withSession(['toast' => 'Your request was sent.'])
        ->get('/en/about')
        ->assertSee('Your request was sent.');
});
