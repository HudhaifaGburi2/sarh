<?php

it('sends the root URL to the Arabic home page', function () {
    $this->get('/')->assertRedirect('/ar');
});

it('renders every site-map page in Arabic (RTL) and English (LTR)', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);
    $dir = $locale === 'ar' ? 'rtl' : 'ltr';
    $other = $locale === 'ar' ? 'en' : 'ar';

    foreach (sitePaths() as $path) {
        $url = rtrim("/{$locale}/{$path}", '/');

        $this->get($url)
            ->assertOk()
            ->assertSee("<html lang=\"{$locale}\" dir=\"{$dir}\">", false)
            ->assertSee('hreflang="x-default"', false)
            // The language switch keeps the same page.
            ->assertSee('href="'.url(rtrim("/{$other}/{$path}", '/')).'" hreflang="'.$other.'"', false);
    }
})->with(['ar', 'en']);

it('uses the Arabic lockup on /ar and the English lockup on /en', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);

    $this->get("/{$locale}")->assertOk()->assertSee("horizontal-{$locale}-reverse", false);
})->with(['ar', 'en']);

it('returns 404 for a locale we do not support', function () {
    $this->get('/fr/about')->assertNotFound();
});
