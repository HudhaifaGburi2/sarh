<?php

/* Where the site speaks of inspection (ADR 0025). Screenshots for docs/screenshots/step-40 land in tests/Browser/Screenshots. */

it('says when an inspection report is issued on the home, quality and product pages', function (string $locale, string $device, int $width, int $height) {
    $this->refreshApplicationWithLocale($locale);
    demoCatalogue();

    foreach (['home' => '', 'quality' => '/quality', 'bitumen' => '/products/bitumen'] as $name => $path) {
        $page = visit("/{$locale}{$path}")->resize($width, $height)->wait(0.8)->assertNoJavaScriptErrors()
            ->assertScript('document.documentElement.scrollWidth <= innerWidth', true);
        $page->script('document.documentElement.classList.remove("motion"); const says = /(Quality and inspection|الجودة والفحص|report issued\?|تقرير الفحص؟)/; const at = [...document.querySelectorAll("main summary, main button, main h2, main h3")].filter((part) => says.test(part.textContent)).at(-1); if (at && at.matches("summary, button")) at.click(); at?.scrollIntoView({ block: "center", behavior: "instant" })');
        $page->wait(1)->screenshot(false, "inspection-{$name}-{$locale}-{$device}");
    }
})->with([['ar', 'desktop', 1440, 900], ['en', 'desktop', 1440, 900], ['ar', 'mobile', 390, 844], ['en', 'mobile', 390, 844]]);
