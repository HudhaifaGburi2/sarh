<?php

/*
 * Public catalogue: /products, a category and a grade, in both languages.
 * Screenshots for docs/screenshots/step-04 land in tests/Browser/Screenshots.
 */

it('shows the catalogue pages on desktop and mobile without sideways scrolling', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);
    demoCatalogue(photos: true);

    $pages = ['products' => 'catalogue-index', 'products/bitumen' => 'catalogue-category', 'products/bitumen/60-70' => 'catalogue-grade'];

    foreach ($pages as $path => $name) {
        foreach (['desktop' => [1440, 900], 'mobile' => [390, 844]] as $device => [$width, $height]) {
            $page = visit("/{$locale}/{$path}")->resize($width, $height)
                ->assertNoJavaScriptErrors()
                ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true);
            $page->script(scrollThrough());
            $page->wait(2)->screenshot(true, "{$name}-{$locale}-{$device}");
        }
    }
})->with(['ar', 'en']);

it('moves through the gallery by button, thumbnail and arrow keys in reading order', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);
    demoCatalogue(photos: true);
    $counter = 'document.querySelector("[data-gallery-counter] bdi").textContent.replace(/\s+/g, " ").trim()';

    $page = visit("/{$locale}/products/bitumen/60-70")->resize(1440, 900)
        ->assertScript($counter, '1 / 2')
        ->assertButtonDisabled('[data-gallery-prev]')
        ->click('[data-gallery-next]')
        ->wait(0.8)
        ->assertScript($counter, '2 / 2')
        ->assertAttribute('[data-thumb="1"]', 'aria-current', 'true')
        ->click('[data-thumb="0"]')
        ->wait(0.8)
        ->assertScript($counter, '1 / 2');

    // "Next" is the arrow that points along the reading direction: left in Arabic.
    $page->keys('[data-slide]:first-child button', $locale === 'ar' ? 'ArrowLeft' : 'ArrowRight')
        ->wait(0.8)
        ->assertScript($counter, '2 / 2')
        ->keys('[data-slide]:last-child button', 'Home')
        ->wait(0.8)
        ->assertScript($counter, '1 / 2')
        ->assertNoJavaScriptErrors();
})->with(['ar', 'en']);

it('opens a photo full screen with a quotation link for that photo', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);
    $grade = demoCatalogue(photos: true);
    $photo = $grade->photos()->first();

    visit("/{$locale}/products/bitumen/60-70")->resize(1440, 900)
        ->click('[data-slide]:first-child button')
        ->wait(1.2)
        ->assertVisible('.pswp')
        ->assertSeeIn('.pswp__caption-bar', $grade->getTranslation('name', $locale))
        ->assertAttributeContains('.pswp__caption-quote', 'href', "product={$grade->id}&photo={$photo->id}")
        ->assertScript('document.querySelector(".pswp__counter").textContent', '1 / 2')
        ->assertScript('document.querySelectorAll(".pswp__counter").length', 1)
        ->screenshot(false, "catalogue-lightbox-{$locale}")
        // The arrow key along the reading direction shows the next photo and its own quotation link.
        ->keys('.pswp', $locale === 'ar' ? 'ArrowLeft' : 'ArrowRight')
        ->wait(0.8)
        ->assertScript('document.querySelector(".pswp__counter").textContent', '2 / 2')
        ->assertAttributeContains('.pswp__caption-quote', 'href', 'photo='.$grade->photos()->last()->id)
        ->keys('.pswp', 'Escape')
        ->wait(0.8)
        ->assertNotPresent('.pswp')
        ->assertNoJavaScriptErrors();
})->with(['ar', 'en']);

it('filters grades by chip and keeps the choice in the address', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);
    demoCatalogue();

    visit("/{$locale}/products/bitumen")->resize(1440, 900)
        ->assertScript('document.querySelectorAll("[data-grade-card]").length', 7)
        ->click('[data-facet="origin"][data-value="iran"]')
        ->wait(1)
        ->assertAttribute('[data-facet="origin"][data-value="iran"]', 'aria-pressed', 'true')
        ->assertScript('document.querySelectorAll("[data-grade-card]").length', 2)
        ->assertScript('decodeURIComponent(location.search).includes("origin[0]=iran")', true)
        ->screenshot(false, "catalogue-filtered-{$locale}")
        ->click('[data-facet="origin"][data-value="iran"]')
        ->wait(1)
        ->assertScript('document.querySelectorAll("[data-grade-card]").length', 7)
        ->assertScript('location.search', '')
        ->assertNoJavaScriptErrors();
})->with(['ar', 'en']);

it('hides the sticky quotation bar while scrolling down and brings it back on the way up', function () {
    $this->refreshApplicationWithLocale('ar');
    demoCatalogue();

    $page = visit('/ar/products/bitumen/60-70')->resize(390, 844)
        ->assertVisible('[data-sticky-quote]')
        ->assertAttribute('[data-sticky-quote]', 'data-hidden', 'false')
        // The bar takes the floating WhatsApp button's place on phones.
        ->assertScript('getComputedStyle(document.getElementById("whatsapp-fab")).display', 'none');

    $page->script('window.scrollTo(0, 1400)');
    $page->wait(0.6)->assertAttribute('[data-sticky-quote]', 'data-hidden', 'true');

    $page->script('window.scrollTo(0, 900)');
    $page->wait(0.6)->assertAttribute('[data-sticky-quote]', 'data-hidden', 'false')
        ->screenshot(false, 'catalogue-sticky-bar-ar');
});
