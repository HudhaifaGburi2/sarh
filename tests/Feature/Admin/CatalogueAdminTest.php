<?php

use App\Filament\Resources\Markets\MarketResource;
use App\Filament\Resources\Markets\Pages\ManageMarkets;
use App\Filament\Resources\PackingTypes\PackingTypeResource;
use App\Filament\Resources\PackingTypes\Pages\ManagePackingTypes;
use App\Filament\Resources\Pages\Pages\EditPage;
use App\Filament\Resources\ProductCategories\Pages\EditProductCategory;
use App\Filament\Resources\ProductCategories\Pages\ListProductCategories;
use App\Filament\Resources\ProductCategories\ProductCategoryResource;
use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Filament\Resources\Products\ProductResource;
use App\Filament\Resources\Products\RelationManagers\GalleryRelationManager;
use App\Filament\Resources\SpecDefinitions\Pages\ManageSpecDefinitions;
use App\Filament\Resources\SpecDefinitions\SpecDefinitionResource;
use App\Models\Market;
use App\Models\Media;
use App\Models\Order;
use App\Models\PackingType;
use App\Models\Page;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\SpecDefinition;
use App\Support\Images\ImageSanitizer;
use Database\Seeders\ReferenceDataSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\Repeater;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(ReferenceDataSeeder::class);
});

it('opens every catalogue page for an editor', function (string $resource, array $pages) {
    $this->actingAs(staff('editor'));
    $category = ProductCategory::factory()->create();
    $product = Product::factory()->for($category, 'category')->create();

    foreach ($pages as $page) {
        $record = match ($resource) {
            ProductResource::class => $product,
            ProductCategoryResource::class => $category,
            default => null,
        };

        $this->get($resource::getUrl($page, $page === 'edit' ? ['record' => $record] : []))->assertOk();
    }
})->with([
    'categories' => [ProductCategoryResource::class, ['index', 'create', 'edit']],
    'products' => [ProductResource::class, ['index', 'create', 'edit']],
    'spec definitions' => [SpecDefinitionResource::class, ['index']],
    'packing types' => [PackingTypeResource::class, ['index']],
    'markets' => [MarketResource::class, ['index']],
]);

it('lets sales look at the catalogue but not change it', function () {
    $this->actingAs(staff('sales'));
    $product = Product::factory()->create();

    $this->get(ProductResource::getUrl('index'))->assertOk();
    $this->get(ProductResource::getUrl('create'))->assertForbidden();
    $this->get(ProductResource::getUrl('edit', ['record' => $product]))->assertForbidden();
});

it('opens a grade whose category was deleted', function () {
    $this->actingAs(staff('editor'));
    $product = Product::factory()->create();
    $product->category->delete();

    $this->get(ProductResource::getUrl('edit', ['record' => $product]))->assertOk();
});

it('publishes from the list for editors, never for sales', function (string $list, string $model, string $column) {
    $record = $model::factory()->create([$column => true]);

    $this->actingAs(staff('sales'));
    Livewire::test($list)->call('updateTableColumnState', $column, (string) $record->getKey(), false);
    expect($record->refresh()->{$column})->toBeTrue();

    $this->actingAs(staff('editor'));
    Livewire::test($list)->call('updateTableColumnState', $column, (string) $record->getKey(), false);
    expect($record->refresh()->{$column})->toBeFalse();
})->with([
    'products' => [ListProducts::class, Product::class, 'is_published'],
    'categories' => [ListProductCategories::class, ProductCategory::class, 'is_published'],
    'markets' => [ManageMarkets::class, Market::class, 'is_active'],
]);

it('creates a grade in Arabic with its spec values', function () {
    $this->actingAs(staff('editor'));
    $category = ProductCategory::factory()->create();
    $penetration = SpecDefinition::query()->where('key', 'penetration')->firstOrFail();
    $undoRepeaterFake = Repeater::fake();

    Livewire::test(CreateProduct::class)
        ->fillForm([
            'category_id' => $category->id,
            'name' => 'بيتومين 60/70',
            'slug' => '60-70',
            'grade_code' => '60/70',
            'summary' => 'درجة اختراق لرصف الطرق.',
            'packing_options' => ['drums_180kg', 'flexitank'],
            'specs' => [
                ['spec_definition_id' => $penetration->id, 'value_min' => 60, 'value_max' => 70, 'value_text' => null, 'is_typical' => false],
            ],
            'key_specs' => [$penetration->id],
            'is_published' => true,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $undoRepeaterFake();

    $product = Product::query()->where('slug', '60-70')->firstOrFail();
    expect($product->getTranslation('name', 'ar'))->toBe('بيتومين 60/70')
        ->and($product->getTranslation('name', 'en', false))->toBe('')
        ->and($product->translationStatus())->toBe(['ar' => true, 'en' => false])
        ->and($product->packing_options)->toBe(['drums_180kg', 'flexitank'])
        ->and($product->specs)->toHaveCount(1)
        ->and($product->specs->first()->displayWithUnit('en'))->toBe('60–70 0.1 mm');
});

it('adds the English text from the language switcher without touching the Arabic', function () {
    $this->actingAs(staff('editor'));
    $product = Product::factory()->create([
        'name' => ['ar' => 'بيتومين 60/70'],
        'summary' => ['ar' => 'درجة اختراق.'],
    ]);

    Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
        ->set('activeLocale', 'en')
        ->fillForm(['name' => 'Bitumen 60/70', 'summary' => 'A penetration grade.'])
        ->call('save')
        ->assertHasNoFormErrors();

    $product->refresh();
    expect($product->getTranslation('name', 'ar'))->toBe('بيتومين 60/70')
        ->and($product->getTranslation('name', 'en'))->toBe('Bitumen 60/70')
        ->and($product->isFullyTranslated())->toBeTrue();
});

it('rejects a grade link already used in the same category', function () {
    $this->actingAs(staff('editor'));
    $existing = Product::factory()->create(['slug' => '60-70']);

    Livewire::test(CreateProduct::class)
        ->fillForm(['category_id' => $existing->category_id, 'name' => 'نسخة', 'slug' => '60-70', 'summary' => 'ملخص'])
        ->call('create')
        ->assertHasFormErrors(['slug' => 'unique']);
});

it('unpublishes several grades at once', function () {
    $this->actingAs(staff('editor'));
    $products = Product::factory()->count(3)->create();

    Livewire::test(ListProducts::class)
        ->callTableBulkAction('unpublish', $products->take(2));

    expect(Product::query()->where('is_published', true)->pluck('id')->all())->toBe([$products[2]->id]);
});

it('uploads gallery photos and edits caption, alt text and focal point', function () {
    if (! ImageSanitizer::available()) {
        $this->markTestSkipped('The imagick extension is required for the photo pipeline.');
    }

    $this->actingAs(staff('editor'));
    $product = Product::factory()->create();

    // Alt text is required in both languages before anything is uploaded.
    Livewire::test(GalleryRelationManager::class, ['ownerRecord' => $product, 'pageClass' => EditProduct::class])
        ->callTableAction('upload', data: [
            'photos' => [UploadedFile::fake()->image('drums.jpg', 1200, 800)],
            'shot_type' => 'packing',
            'alt' => ['ar' => '', 'en' => 'Drums'],
        ])->assertHasTableActionErrors(['alt.ar' => 'required']);
    expect($product->media()->count())->toBe(0);

    $component = Livewire::test(GalleryRelationManager::class, ['ownerRecord' => $product, 'pageClass' => EditProduct::class]);
    $component->callTableAction('upload', data: [
        'photos' => [UploadedFile::fake()->image('drums.jpg', 1200, 800)],
        'shot_type' => 'packing',
        'alt' => ['ar' => 'براميل', 'en' => 'Drums'],
    ])->assertHasNoTableActionErrors();

    /** @var Media $media */
    $media = $product->getFirstMedia('gallery');
    expect($media->hasAlt())->toBeTrue()
        ->and($media->alt('en'))->toBe('Drums')
        ->and($media->shotType()?->value)->toBe('packing')
        ->and($media->isLowResolution())->toBeTrue()
        ->and($media->hasGeneratedConversion('card-avif'))->toBeTrue();

    $component->callTableAction('edit', $media, data: [
        'caption' => ['ar' => 'براميل جاهزة للشحن', 'en' => 'Drums ready to ship'],
        'alt' => ['ar' => 'براميل بيتومين', 'en' => 'Bitumen drums'],
        'shot_type' => 'packing',
        'focal' => ['x' => 30, 'y' => 70],
    ])->assertHasNoTableActionErrors();

    $media->refresh();
    expect($media->caption('en'))->toBe('Drums ready to ship')
        ->and($media->alt('ar'))->toBe('براميل بيتومين')
        ->and($media->focal())->toBe([30, 70])
        ->and($media->getCustomProperty('width'))->toBe(1200);
});

it('switches the admin interface language', function () {
    $this->actingAs(staff('editor'));

    $this->get(ProductResource::getUrl('index'))->assertSee('lang="ar"', false)->assertSee('المنتجات والدرجات');

    $this->get(route('filament.admin.language', 'en'))->assertRedirect();

    // Filament keeps the built navigation for the life of the app instance, which spans
    // every request of a test, so only the page language and heading are checked here.
    $this->get(ProductResource::getUrl('index'))->assertSee('lang="en"', false)->assertSee('Products and grades');
});

it('shows the translation status in the list', function () {
    $this->actingAs(staff('editor'));
    $product = Product::factory()->create(['name' => ['ar' => 'بيتومين'], 'summary' => ['ar' => 'ملخص']]);

    Livewire::test(ListProducts::class)
        ->assertTableColumnStateSet('translation_status', ['AR ✓', 'EN ✗'], $product);
});

it('links a grade to its public page in the language being edited', function () {
    $this->actingAs(staff('editor'));
    $category = ProductCategory::factory()->create(['slug' => 'bitumen']);
    $product = Product::factory()->for($category, 'category')->create(['slug' => '60-70']);

    Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
        ->assertActionHasUrl('view_on_site', url('ar/products/bitumen/60-70'))
        ->assertActionShouldOpenUrlInNewTab('view_on_site')
        ->set('activeLocale', 'en')
        ->assertActionHasUrl('view_on_site', url('en/products/bitumen/60-70'));
});

it('keeps the language of a spec sheet on the file', function () {
    $this->actingAs(staff('editor'));
    $product = Product::factory()->create();
    $product->addMediaFromString("%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n")
        ->usingFileName('spec.pdf')
        ->toMediaCollection('spec_sheet');

    Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
        ->assertFormSet(['spec_sheet_language' => null])
        ->fillForm(['spec_sheet_language' => 'ar_en'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($product->fresh()->getFirstMedia('spec_sheet')->getCustomProperty('language'))->toBe('ar_en');

    Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
        ->assertFormSet(['spec_sheet_language' => 'ar_en'])
        ->fillForm(['spec_sheet_language' => null])
        ->call('save');

    expect($product->fresh()->getFirstMedia('spec_sheet')->hasCustomProperty('language'))->toBeFalse();
});

it('keeps what other records need, and says why it was not deleted', function () {
    $this->actingAs(staff('owner'));
    $order = Order::factory()->create();
    $product = $order->product;
    $definition = SpecDefinition::query()->firstOrFail();
    $product->specs()->create(['spec_definition_id' => $definition->id, 'value_min' => 1, 'sort' => 1]);
    $packing = PackingType::query()->firstOrFail();
    $product->update(['packing_options' => [$packing->key]]);
    $kept = __('admin.actions.in_use');

    Livewire::test(EditProductCategory::class, ['record' => $product->category->getRouteKey()])->callAction('delete')->assertNotified($kept);
    Livewire::test(ManageSpecDefinitions::class)->callAction(TestAction::make('delete')->table($definition))->assertNotified($kept);
    Livewire::test(ManagePackingTypes::class)->callAction(TestAction::make('delete')->table($packing))->assertNotified($kept);
    $product->delete();
    Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])->callAction('forceDelete')->assertNotified($kept);

    expect($product->category->fresh()->trashed())->toBeFalse()
        ->and($product->fresh())->not->toBeNull()
        ->and(SpecDefinition::query()->whereKey($definition->id)->exists())->toBeTrue()
        ->and(PackingType::query()->whereKey($packing->id)->exists())->toBeTrue();

    // Nobody needs these: they go.
    $unused = ProductCategory::factory()->create();
    Livewire::test(EditProductCategory::class, ['record' => $unused->getRouteKey()])->callAction('delete')->assertHasNoActionErrors();
    expect($unused->fresh()->trashed())->toBeTrue();
});

it('takes an empty place in the list as 0 and refuses one that does not fit', function (string $page) {
    $this->actingAs(staff('owner'));
    $record = $page::getResource()::getModel()::query()->first() ?? $page::getResource()::getModel()::factory()->create();

    Livewire::test($page)->callAction(TestAction::make('edit')->table($record), ['sort' => ''])->assertHasNoActionErrors();
    expect($record->fresh()->sort)->toBe(0);

    Livewire::test($page)->callAction(TestAction::make('edit')->table($record), ['sort' => '99999999999'])->assertHasActionErrors(['sort']);
})->with([ManageSpecDefinitions::class, ManagePackingTypes::class, ManageMarkets::class]);

it('refuses product numbers that do not fit instead of failing', function () {
    $this->actingAs(staff('owner'));
    $product = Product::factory()->create(['packing_options' => []]);
    $definition = SpecDefinition::query()->firstOrFail();
    $edit = fn (array $data) => Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])->fillForm($data)->call('save');

    $edit(['min_order_mt' => '99999999999999', 'specs' => ['a' => ['spec_definition_id' => $definition->id, 'value_min' => '999999999999999']]])
        ->assertHasFormErrors(['min_order_mt', 'specs.a.value_min']);
    $edit(['sort' => '', 'min_order_mt' => '25'])->assertHasNoFormErrors();
    expect($product->fresh()->sort)->toBe(0);
});

it('takes a country code typed in small letters', function () {
    $this->actingAs(staff('owner'));
    Livewire::test(ManageMarkets::class)->callAction('create', ['name' => 'سوق', 'country_iso3' => 'zmb', 'sort' => 1])->assertHasNoActionErrors();
    expect(Market::query()->where('country_iso3', 'ZMB')->exists())->toBeTrue();

    Livewire::test(ManageMarkets::class)->callAction('create', ['name' => 'سوق', 'country_iso3' => 'zmb'])->assertHasActionErrors(['country_iso3']);
});

it('creates a product without specs, with no blank row to delete first', function () {
    $this->actingAs(staff('editor'));

    Livewire::test(CreateProduct::class)
        ->fillForm(['category_id' => ProductCategory::factory()->create()->id, 'name' => 'كبريت', 'slug' => 'plain', 'summary' => 'ملخص'])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Product::query()->where('slug', 'plain')->firstOrFail()->specs()->count())->toBe(0);
});

it('keeps photos and documents uploaded in a form where visitors can open them', function () {
    $this->actingAs(staff('editor'));
    Storage::fake('local');
    Storage::fake('media');
    $product = Product::factory()->create(['packing_options' => []]);
    $page = Page::query()->firstOrFail();

    Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
        ->fillForm(['hero' => UploadedFile::fake()->image('hero.jpg', 1200, 800), 'spec_sheet' => UploadedFile::fake()->createWithContent('sheet.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF")])
        ->call('save')->assertHasNoFormErrors();
    Livewire::test(EditPage::class, ['record' => $page->getRouteKey()])
        ->fillForm(['film' => UploadedFile::fake()->createWithContent('film.mp4', "\0\0\0\x18ftypmp42\0\0\0\0mp42isom".str_repeat("\0", 64))->mimeType('video/mp4')])
        ->call('save')->assertHasNoFormErrors();

    expect($product->fresh()->media->pluck('disk', 'collection_name')->sortKeys()->all())->toBe(['hero' => 'media', 'spec_sheet' => 'media'])
        ->and($page->fresh()->getFirstMedia('film')?->disk)->toBe('media');
});

it('names a refused file in Arabic', function () {
    $this->actingAs(staff('editor'));
    app()->setLocale('ar');
    $product = Product::factory()->create(['packing_options' => []]);

    $form = Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
        ->fillForm(['hero' => UploadedFile::fake()->create('letter.txt', 5, 'text/plain')])
        ->call('save')->assertHasFormErrors(['hero']);

    expect(json_encode($form->errors()->messages(), JSON_UNESCAPED_UNICODE))->toContain('«الصورة الرئيسية»');
});
