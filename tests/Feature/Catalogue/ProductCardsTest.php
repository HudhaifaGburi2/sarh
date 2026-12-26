<?php

/*
 * The products as cards on /products (ADR 0025): what staff write in the admin is what the client chooses from.
 */

use App\Enums\ProductFamily;
use App\Filament\Resources\ProductCategories\Pages\EditProductCategory;
use App\Livewire\QuoteForm;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\QuoteRequest;
use Filament\Forms\Components\Repeater;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

/** The live site after `sarh:products`. The sizes of the pictures are only made where a test looks at them. */
function productCards(bool $pictures = false): void
{
    fakeMediaDisk();
    $pictures || Queue::fake();
    test()->artisan('sarh:products')->assertSuccessful();
}

function cardOf(ProductFamily $family): ProductCategory
{
    return ProductCategory::query()->where('family', $family)->sole();
}

it('makes the three cards on an empty site, each with its picture, choices and button', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);
    productCards(pictures: true);

    $page = $this->get("/{$locale}/products")->assertOk()
        ->assertSeeInOrder(['data-product-card="bitumen"', 'data-product-card="sulfur"', 'data-product-card="crude-oil"'], false)
        ->assertSee(['VG 30', 'IS 73', 'PG 64-22', 'AASHTO M 320', '50/70', 'EN 12591', '60–70'])
        ->assertSee($locale === 'ar' ? ['كتل', 'مسحوق', 'خفيف', 'اختر المواصفة', 'قيم نموذجية'] : ['Lumps', 'Powder', 'Light', 'Choose the spec', 'Typical values'])
        ->assertSee('99.8 %')->assertDontSee($locale === 'ar' ? 'حبيبي' : 'ranular')
        // Works without JavaScript: a plain form that opens /quote.
        ->assertSee('action="'.url("/{$locale}/quote").'"', false);

    expect(substr_count($page->content(), 'data-product-card="'))->toBe(3)
        ->and(ProductCategory::query()->get()->every(fn (ProductCategory $card) => $card->getFirstMedia('hero')?->hasGeneratedConversion('card-webp') === true))->toBeTrue();

    $this->get("/{$locale}/products/bitumen/60-70")->assertOk()->assertSee(['ASTM D946', 'AASHTO T 102', '1.01–1.06']);
    // The sulfur has the values of a tested sample: typical, each one marked, and under no standard.
    $sulfur = $this->get("/{$locale}/products/sulfur/lumps-powder")->assertOk()->assertSee(['99.8 %', '0.063 %', '0.081 %', '0.031 %', '0.022 %']);
    expect(substr_count($sulfur->content(), $locale === 'ar' ? '>نموذجية<' : '>typical<'))->toBe(7);
})->with(['ar', 'en']);

it('leaves what staff wrote when it runs again, and hides the rest only when asked', function () {
    fakeMediaDisk();
    Queue::fake();
    demoCatalogue();
    $this->artisan('sarh:products')->expectsOutputToContain('--only')->assertSuccessful();

    $grade = Product::query()->where('grade_code', '60/70')->sole();
    expect($grade->specs()->count())->toBe(8)
        ->and($grade->standard)->toBe('ASTM D946')
        ->and(Product::query()->where('slug', '80-100')->sole()->is_published)->toBeTrue();

    cardOf(ProductFamily::Sulfur)->update(['tagline' => ['ar' => 'نص الفريق', 'en' => 'Our own words']]);
    $this->artisan('sarh:products', ['--only' => true])->assertSuccessful();

    expect(cardOf(ProductFamily::Sulfur)->getTranslation('tagline', 'ar'))->toBe('نص الفريق')
        ->and(Product::query()->published()->orderBy('id')->pluck('slug')->all())->toEqualCanonicalizing(['60-70', 'lumps-powder'])
        ->and(ProductCategory::query()->where('is_published', true)->count())->toBe(3);
});

it('adds a card for every category staff publish, with its grades as the choices', function () {
    $this->refreshApplicationWithLocale('ar');
    productCards();
    $card = ProductCategory::factory()->create(['slug' => 'wax', 'name' => ['ar' => 'شمع', 'en' => 'Wax']]);
    $grade = Product::factory()->for($card, 'category')->create(['grade_code' => 'W-1', 'packing_options' => ['bitubag']]);
    Product::factory()->for($card, 'category')->unpublished()->create(['grade_code' => 'W-2']);

    $this->get('/ar/products')->assertSee('data-product-card="wax"', false)->assertSee('W-1')->assertDontSee('W-2');
    expect($card->cardChoices()->keys()->all())->toBe(["g{$grade->id}"])->and($card->packingTypes()->pluck('key')->all())->toBe(['bitubag']);
});

it('lets staff change the choices in the admin', function () {
    productCards();
    $this->actingAs(staff('editor'));
    $undo = Repeater::fake();

    Livewire::test(EditProductCategory::class, ['record' => cardOf(ProductFamily::Sulfur)->getRouteKey()])
        ->fillForm(['choices' => [['name_ar' => 'سائل', 'name_en' => 'Liquid', 'note' => '135 °C', 'product_id' => null]], 'packing_options' => ['bulk_truck']])
        ->call('save')->assertHasNoFormErrors();
    $undo();

    $card = cardOf(ProductFamily::Sulfur);
    expect($card->cardChoices('ar')->first())->key->toBe('liquid')->note->toBe('135 °C')
        ->and($card->cardChoices('ar')->first()->name->text)->toBe('سائل')
        ->and($card->packingTypes()->pluck('key')->all())->toBe(['bulk_truck']);
});

it('opens the form with what was chosen on the card, also from a link', function () {
    $this->refreshApplicationWithLocale('ar');
    productCards();
    $card = cardOf(ProductFamily::Bitumen);

    $this->get("/ar/quote?category={$card->id}&choice=vg-30&packing=bulk_truck")->assertOk()->assertSee('data-quote-category="'.$card->id.'"', false);

    Livewire::test(QuoteForm::class, ['sheet' => true])
        ->call('prefill', null, null, $card->id, 'vg-30', 'bulk_truck')
        ->assertSet('categoryId', $card->id)->assertSet('choice', 'vg-30')->assertSet('packing', 'bulk_truck')
        // Nonsense in the link chooses nothing.
        ->call('prefill', null, null, $card->id, 'gold', 'suitcase')->assertSet('choice', '')->assertSet('packing', '')
        // Another product, from the list in the form.
        ->call('pick', 'c'.cardOf(ProductFamily::CrudeOil)->id)->assertSet('categoryId', cardOf(ProductFamily::CrudeOil)->id)
        ->call('pick', (string) $card->products()->value('id'))->assertSet('categoryId', null)->assertSet('productId', $card->products()->value('id'));
});

it('keeps the request as the client chose it', function (ProductFamily $family, string $choice, string $name, ?string $standard, int $specs, string $packing = 'bulk_truck') {
    $this->refreshApplicationWithLocale('ar');
    productCards();
    $card = cardOf($family);

    $form = Livewire::test(QuoteForm::class)->call('prefill', null, null, $card->id, $choice, $packing);

    foreach (['name' => 'أحمد خالد', 'company' => 'شركة الطرق', 'country' => 'JOR', 'phoneCountry' => 'JOR', 'phone' => '0791234567', 'quantity' => '500', 'consent' => true] as $field => $value) {
        $form->set($field, $value);
    }

    $form->call('submit')->assertHasNoErrors();

    $quote = QuoteRequest::sole();
    expect($quote)->category_id->toBe($card->id)->destination_port->toBeNull()->packing_key->toBe($packing)
        ->and($quote->productName())->toBe($name)
        ->and($quote->product_snapshot['standard'] ?? null)->toBe($standard)
        ->and($quote->product_snapshot['key_specs'] ?? [])->toHaveCount($specs)
        ->and($quote->product_id === null)->toBe($family === ProductFamily::CrudeOil);
})->with([
    'our 60/70' => [ProductFamily::Bitumen, '60-70', 'بيتومين 60/70', 'ASTM D946', 3],
    // The limits of ASTM D946 are not those of the Indian standard.
    'under the name of India' => [ProductFamily::Bitumen, 'vg-30', 'بيتومين 60/70 (VG 30)', 'IS 73', 0],
    'nothing chosen' => [ProductFamily::Bitumen, '', 'بيتومين 60/70', 'ASTM D946', 3],
    'a form of sulfur' => [ProductFamily::Sulfur, 'lumps', 'كبريت (كتل)', null, 3, 'jumbo_bag_1mt'],
    'without a grade' => [ProductFamily::CrudeOil, 'light', 'نفط خام · خفيف', 'API > 31.1°', 0],
    'only the product' => [ProductFamily::CrudeOil, '', 'نفط خام', null, 0],
]);
