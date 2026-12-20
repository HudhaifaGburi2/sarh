<?php

use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductSpec;
use App\Models\SpecDefinition;
use Illuminate\Database\QueryException;
use Spatie\Activitylog\Models\Activity;

it('stores translatable fields as JSON per locale', function () {
    $category = ProductCategory::factory()->create(['name' => ['ar' => 'البيتومين', 'en' => 'Bitumen']]);

    expect($category->getTranslation('name', 'ar'))->toBe('البيتومين')
        ->and($category->getTranslation('name', 'en'))->toBe('Bitumen')
        ->and(json_decode((string) $category->getRawOriginal('name'), true))->toBe(['ar' => 'البيتومين', 'en' => 'Bitumen']);
});

it('reports which locales are complete', function () {
    expect(ProductCategory::factory()->create()->translationStatus())->toBe(['ar' => true, 'en' => true])
        ->and(ProductCategory::factory()->englishMissing()->create()->translationStatus())->toBe(['ar' => true, 'en' => false]);
});

it('keeps grade links unique within a category only', function () {
    [$bitumen, $sulfur] = ProductCategory::factory()->count(2)->create();
    Product::factory()->for($bitumen, 'category')->create(['slug' => 'standard']);
    Product::factory()->for($sulfur, 'category')->create(['slug' => 'standard']);

    expect(fn () => Product::factory()->for($bitumen, 'category')->create(['slug' => 'standard']))
        ->toThrow(QueryException::class);
});

it('publishes a grade only when its category is published', function () {
    $live = Product::factory()->create();
    Product::factory()->unpublished()->create();
    Product::factory()->for(ProductCategory::factory()->unpublished(), 'category')->create();

    expect(Product::query()->published()->pluck('id')->all())->toBe([$live->id]);
});

it('returns the card specs in the chosen order', function () {
    $product = Product::factory()->create();
    [$penetration, $softening, $ductility] = SpecDefinition::factory()->count(3)->create();
    foreach ([$penetration, $softening, $ductility] as $definition) {
        ProductSpec::factory()->for($product)->for($definition, 'definition')->create();
    }
    $product->update(['key_specs' => [$ductility->id, $penetration->id]]);

    expect($product->fresh()->keySpecs()->pluck('spec_definition_id')->all())->toBe([$ductility->id, $penetration->id]);
});

it('keeps soft-deleted grades out of queries but restorable', function () {
    $product = Product::factory()->create();
    $product->delete();

    expect(Product::query()->count())->toBe(0)
        ->and(Product::withTrashed()->count())->toBe(1);
});

it('records who changed a grade in the activity log', function () {
    $editor = staff('editor');
    $this->actingAs($editor);
    $product = Product::factory()->create();

    $product->update(['grade_code' => '80/100']);

    $activity = Activity::query()->latest('id')->first();
    expect($activity->log_name)->toBe('catalogue')
        ->and($activity->event)->toBe('updated')
        ->and($activity->causer_id)->toBe($editor->id)
        ->and($activity->subject_id)->toBe($product->id);
});
