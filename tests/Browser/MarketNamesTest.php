<?php

use Database\Seeders\PagesSeeder;

/*
| The market names of bitumen on phones, tablets and wide screens (ADR 0025).
*/

it('shows the four names of bitumen at every width', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);
    fakeMediaDisk();
    $this->seed(PagesSeeder::class);
    $this->artisan('sarh:products')->assertSuccessful();

    foreach (['small' => 320, 'mobile' => 390, 'tablet' => 820, 'desktop' => 1440] as $device => $width) {
        foreach (['grade' => '/products/bitumen/60-70', 'category' => '/products/bitumen'] as $name => $path) {
            $page = visit("/{$locale}{$path}")->resize($width, 844)
                ->assertNoJavaScriptErrors()
                ->assertScript('document.querySelectorAll("[data-market-names] li").length', 4)
                ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
                // No name is cut or runs out of its box.
                ->assertScript('[...document.querySelectorAll("[data-market-names] li")].every((li) => li.scrollWidth <= li.clientWidth)', true);
            $page->script(scrollThrough());
            $page->script('document.querySelector("[data-market-names]").scrollIntoView({ block: "center" })');
            $page->wait(1)->screenshot(false, "market-names-{$name}-{$locale}-{$device}");
        }
    }

    foreach (['small' => 320, 'mobile' => 390, 'tablet' => 820, 'desktop' => 1440] as $device => $width) {
        $page = visit("/{$locale}")->resize($width, 844)->assertNoJavaScriptErrors()
            ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true);
        $page->script(scrollThrough());
        $page->script('document.querySelector("[data-showcase-panel=\"0\"] dl").scrollIntoView({ block: "center" })');
        $page->wait(1)->screenshot(false, "market-names-home-{$locale}-{$device}");
    }
})->with(['ar', 'en']);
