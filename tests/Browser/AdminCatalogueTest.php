<?php

/*
 * Catalogue admin in both interface languages, on desktop and mobile. Screenshots go to
 * tests/Browser/Screenshots (copied to docs/screenshots/step-03 for the pull request).
 */

use App\Filament\Resources\Products\ProductResource;
use App\Models\Media;
use App\Models\Product;
use App\Support\Images\ImageSanitizer;
use Database\Seeders\DemoCatalogueSeeder;
use Database\Seeders\ReferenceDataSeeder;

dataset('locales', ['ar', 'en']);

beforeEach(function () {
    $this->seed([ReferenceDataSeeder::class, DemoCatalogueSeeder::class]);
    $this->product = Product::query()->where('slug', '60-70')->firstOrFail();

    if (ImageSanitizer::available()) {
        // The placeholder photos: one 2400px wide, one 1600px (flagged as low resolution).
        foreach (['placeholder-horizon.jpg' => 'product', 'placeholder-sulfur.jpg' => 'packing'] as $file => $shot) {
            $this->product->addMedia(resource_path("images/source/{$file}"))
                ->preservingOriginal()
                ->withCustomProperties([
                    'shot_type' => $shot,
                    'caption' => ['ar' => 'صورة اختبار', 'en' => 'Test photo'],
                    'alt' => ['ar' => 'صورة اختبار', 'en' => 'Test photo'],
                ])
                ->toMediaCollection('gallery');
        }
    }
});

function adminAs(string $locale): void
{
    test()->actingAs(staff('editor'));

    if ($locale === 'en') {
        // visit() is lazy: the assertion makes the browser actually open the page.
        visit(route('filament.admin.language', 'en'))->assertScript('document.documentElement.lang', 'en');
    }
}

function tab(string $key): string
{
    return "[x-on\\:click*=\"selectTab('{$key}'\"]";
}

it('lists grades with photos, categories and translation status', function (string $locale) {
    adminAs($locale);

    visit(ProductResource::getUrl('index'))->resize(1440, 900)
        ->assertNoJavaScriptErrors()
        ->assertScript('document.documentElement.lang', $locale)
        ->assertSee($locale === 'ar' ? 'المنتجات والدرجات' : 'Products and grades')
        ->assertSee('EN ✓')
        ->assertScript('[...document.querySelectorAll(".fi-ta-row img")].every((img) => img.complete && img.naturalWidth > 0)', true)
        ->screenshot(false, "admin-products-{$locale}-desktop");

    visit(ProductResource::getUrl('index'))->resize(390, 844)
        ->assertNoJavaScriptErrors()
        ->screenshot(false, "admin-products-{$locale}-mobile");
})->with('locales');

it('edits a grade across its tabs', function (string $locale) {
    adminAs($locale);
    $url = ProductResource::getUrl('edit', ['record' => $this->product]);

    $page = visit($url)->resize(1440, 900)->assertNoJavaScriptErrors();
    $page->screenshot(true, "admin-product-{$locale}-desktop");

    $page->click(tab('specs'))->wait(0.5)
        ->assertSee($locale === 'ar' ? 'الاختراق عند 25 °م' : 'Penetration at 25 °C')
        ->screenshot(true, "admin-product-specs-{$locale}");

    $page->click(tab('seo'))->wait(0.5)
        ->assertSee($locale === 'ar' ? 'معاينة نتيجة البحث' : 'Search result preview')
        ->assertScript('document.querySelector("[data-share-preview]")?.naturalWidth', 1200)
        // The preview follows the content being edited (Arabic), whatever the interface language.
        ->assertSee('/ar/products/bitumen/60-70')
        ->assertSee('بيتومين 60/70 | صرح الأفق')
        ->screenshot(false, "admin-product-seo-{$locale}");

    $page->click(tab('gallery'))->wait(1)
        ->assertScript('[...document.querySelectorAll(".fi-ta-row img")].every((img) => img.complete && img.naturalWidth > 0)', true)
        ->assertSee($locale === 'ar' ? 'دقة منخفضة' : 'Low resolution')
        ->screenshot(false, "admin-gallery-{$locale}");

    visit($url)->resize(390, 844)
        ->assertNoJavaScriptErrors()
        ->screenshot(false, "admin-product-{$locale}-mobile");
})->with('locales');

it('sets a photo focal point by clicking the photo', function () {
    if (! ImageSanitizer::available()) {
        $this->markTestSkipped('The imagick extension is required for the photo pipeline.');
    }

    adminAs('ar');
    $page = visit(ProductResource::getUrl('edit', ['record' => $this->product]))->resize(1440, 900);
    $page->click(tab('gallery'))->wait(1);
    $page->click('tr.fi-ta-row:first-of-type [wire\\:click*="mountAction(\'edit\'"]')->wait(1)
        ->assertVisible('[data-focal-picker]');

    // Click a quarter from the left and three quarters down the photo.
    $page->script('(() => { const box = document.querySelector("[data-focal-picker]").getBoundingClientRect(); document.querySelector("[data-focal-picker]").dispatchEvent(new MouseEvent("click", { bubbles: true, clientX: box.left + box.width * 0.25, clientY: box.top + box.height * 0.75 })); })()');
    $page->wait(0.3)->screenshot(false, 'admin-photo-edit-ar');
    $page->click('.fi-modal-window button[type="submit"]')->wait(1)->assertNoJavaScriptErrors();

    /** @var Media $media */
    $media = $this->product->getMedia('gallery')->first();
    expect($media->refresh()->focal())->toBe([25, 75]);
});
