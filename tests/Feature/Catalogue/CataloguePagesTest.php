<?php

use App\Enums\ProductColor;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductSpec;
use App\Models\SpecDefinition;
use App\Support\CatalogueMenu;
use Database\Seeders\ReferenceDataSeeder;

/** A published category with one published grade that has three specs, and one draft grade. */
function catalogueFixture(): array
{
    test()->seed(ReferenceDataSeeder::class);

    $category = ProductCategory::factory()->create([
        'slug' => 'bitumen',
        'name' => ['ar' => 'البيتومين', 'en' => 'Bitumen'],
        'tagline' => ['ar' => 'درجات الاختراق والأداء.', 'en' => 'Penetration and performance grades.'],
        'product_color' => ProductColor::Bitumen,
    ]);

    $grade = Product::factory()->for($category, 'category')->create([
        'slug' => '60-70',
        'grade_code' => '60/70',
        'name' => ['ar' => 'بيتومين 60/70', 'en' => 'Bitumen 60/70'],
        'standard' => 'ASTM D946 / EN 12591',
        'packing_options' => ['drums_180kg', 'bulk_truck'],
        'min_order_mt' => 100,
    ]);

    $penetration = SpecDefinition::query()->where('key', 'penetration')->firstOrFail();
    $flash = SpecDefinition::query()->where('key', 'flash_point')->firstOrFail();
    $density = SpecDefinition::query()->where('key', 'density')->firstOrFail();

    ProductSpec::factory()->for($grade)->create(['spec_definition_id' => $penetration->id, 'value_min' => 60, 'value_max' => 70, 'sort' => 0]);
    ProductSpec::factory()->for($grade)->create(['spec_definition_id' => $flash->id, 'value_min' => 232, 'value_max' => null, 'sort' => 1]);
    ProductSpec::factory()->for($grade)->create(['spec_definition_id' => $density->id, 'value_min' => 1.01, 'value_max' => 1.06, 'is_typical' => true, 'sort' => 2]);
    $grade->update(['key_specs' => [$penetration->id, $flash->id]]);

    $draft = Product::factory()->for($category, 'category')->unpublished()->create([
        'slug' => 'draft-grade',
        'grade_code' => 'DR-1',
        'name' => ['ar' => 'درجة مسودة', 'en' => 'Draft grade'],
    ]);

    return [$category, $grade, $draft];
}

it('lists the published categories on /products', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);
    [$category] = catalogueFixture();
    $hidden = ProductCategory::factory()->unpublished()->create(['name' => ['ar' => 'فئة مخفية', 'en' => 'Hidden category']]);

    $this->get("/{$locale}/products")
        ->assertOk()
        ->assertSee('data-category-grid', false)
        ->assertSee(url("/{$locale}/products/bitumen"), false)
        ->assertSee($category->getTranslation('name', $locale))
        // The published grade is what can be chosen, the draft is not.
        ->assertSee('60/70')
        ->assertDontSee('DR-1')
        ->assertDontSee($hidden->getTranslation('name', $locale));
})->with(['ar', 'en']);

it('shows a category with its published grades only', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);
    [, $grade, $draft] = catalogueFixture();

    $this->get("/{$locale}/products/bitumen")
        ->assertOk()
        ->assertSee('data-product="bitumen"', false)
        ->assertSee('data-grade-grid', false)
        ->assertSee($grade->getTranslation('name', $locale))
        ->assertSee(url("/{$locale}/products/bitumen/60-70"), false)
        ->assertDontSee($draft->getTranslation('name', $locale))
        ->assertSee('"@type":"BreadcrumbList"', false)
        ->assertSee(__('catalogue.category.faq_title', [], $locale))
        ->assertDontSee('noindex', false);
})->with(['ar', 'en']);

it('shows a grade with its specification, packing and actions', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);
    [, $grade] = catalogueFixture();

    $response = $this->get("/{$locale}/products/bitumen/60-70")->assertOk();

    $response
        ->assertSee('>60/70</bdi>', false)
        ->assertSee('data-spec-table', false)
        // Groups in order, test methods, values left to right with units.
        ->assertSeeInOrder([__('catalogue.spec_group.physical', [], $locale), __('catalogue.spec_group.thermal', [], $locale)])
        ->assertSee('ASTM D5')
        ->assertSee('<bdi dir="ltr">60–70 0.1 mm</bdi>', false)
        ->assertSee('<bdi dir="ltr">≥ 232 °C</bdi>', false)
        ->assertSee(__('catalogue.grade.typical', [], $locale))
        ->assertSee(__('catalogue.grade.specs_note', [], $locale))
        // Packing tiles and the quote links that carry the grade.
        ->assertSee(__('catalogue.grade.packing', [], $locale))
        ->assertSee(url("/{$locale}/quote").'?product='.$grade->id, false)
        ->assertSee('data-sticky-quote', false)
        ->assertSee('property="og:type" content="product"', false)
        ->assertDontSee('data-translation-missing', false);
})->with(['ar', 'en']);

it('returns 404 for unknown, unpublished or misplaced catalogue pages', function () {
    $this->refreshApplicationWithLocale('en');
    [$category] = catalogueFixture();
    ProductCategory::factory()->unpublished()->create(['slug' => 'hidden']);
    $other = ProductCategory::factory()->create(['slug' => 'sulfur']);

    $this->get('/en/products/nope')->assertNotFound();
    $this->get('/en/products/hidden')->assertNotFound();
    $this->get('/en/products/bitumen/nope')->assertNotFound();
    $this->get('/en/products/bitumen/draft-grade')->assertNotFound();
    // A grade only lives under its own category.
    $this->get("/en/products/{$other->slug}/60-70")->assertNotFound();
    expect($category->products()->count())->toBe(2);
});

it('lets staff preview drafts with a banner and noindex', function () {
    $this->refreshApplicationWithLocale('ar');
    catalogueFixture();
    $this->actingAs(staff('sales'));

    $this->get('/ar/products/bitumen/draft-grade')
        ->assertOk()
        ->assertSee('data-preview-banner', false)
        ->assertSee('content="noindex, follow"', false)
        ->assertSee('درجة مسودة');

    // Drafts also show in the category grid for staff.
    $this->get('/ar/products/bitumen')->assertOk()->assertSee('درجة مسودة');
});

it('shows the Arabic text, marked as Arabic, where the English is missing', function () {
    $this->refreshApplicationWithLocale('en');
    [, $grade] = catalogueFixture();
    $grade->forgetTranslation('name', 'en')->forgetTranslation('summary', 'en')->save();

    $this->get('/en/products/bitumen/60-70')
        ->assertOk()
        ->assertSee('<h1 lang="ar" dir="rtl" class="heading text-h2">بيتومين 60/70</h1>', false)
        ->assertSee('data-translation-missing', false)
        ->assertSee('content="noindex, follow"', false);
});

it('lists spec sheets with their size and language', function () {
    $this->refreshApplicationWithLocale('en');
    [, $grade] = catalogueFixture();
    $grade->addMediaFromString("%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n")
        ->usingFileName('60-70-spec-sheet.pdf')
        ->withCustomProperties(['language' => 'ar_en'])
        ->toMediaCollection('spec_sheet');

    $this->get('/en/products/bitumen/60-70')
        ->assertOk()
        ->assertSee(__('catalogue.grade.spec_sheet', [], 'en'))
        ->assertSee('download="60-70-spec-sheet.pdf"', false)
        ->assertSee(__('catalogue.grade.document_language.ar_en', [], 'en'))
        ->assertSee('data-track="spec_download"', false);
});

it('builds the menu from the catalogue and refreshes it when a category changes', function () {
    $this->refreshApplicationWithLocale('en');
    [$category] = catalogueFixture();

    expect(CatalogueMenu::categories())->toHaveCount(1)
        ->and(CatalogueMenu::categories()[0])->toMatchArray(['slug' => 'bitumen', 'color' => 'bitumen', 'grades' => ['60/70']]);

    $category->update(['name' => ['ar' => 'البيتومين', 'en' => 'Asphalt bitumen']]);

    $this->get('/en')
        ->assertOk()
        ->assertSee('Asphalt bitumen')
        ->assertSee(url('/en/products/bitumen'), false);

    // A category with products is kept, so they go first.
    $category->products()->withTrashed()->get()->each->forceDelete();
    $category->delete();
    expect(CatalogueMenu::categories())->toBe([]);
});
