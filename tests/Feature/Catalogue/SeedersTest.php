<?php

use App\Models\Market;
use App\Models\PackingType;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\SpecDefinition;
use Database\Seeders\DemoCatalogueSeeder;
use Database\Seeders\ReferenceDataSeeder;

it('seeds reference data and can run again without duplicates', function () {
    $this->seed(ReferenceDataSeeder::class);
    $this->seed(ReferenceDataSeeder::class);

    expect(SpecDefinition::query()->count())->toBe(34)
        ->and(PackingType::query()->count())->toBe(6)
        ->and(Market::query()->count())->toBe(16)
        ->and(Market::query()->where('country_iso3', 'SAU')->exists())->toBeTrue()
        ->and(Market::query()->where('country_iso3', 'KSA')->exists())->toBeFalse()
        ->and(SpecDefinition::query()->where('key', 'penetration')->value('test_method'))->toBe('ASTM D5');
});

it('seeds a placeholder catalogue with specs and card specs', function () {
    $this->seed([ReferenceDataSeeder::class, DemoCatalogueSeeder::class]);
    $this->seed(DemoCatalogueSeeder::class);

    $grade = Product::query()->where('slug', '60-70')->firstOrFail();

    // Outside local development the placeholder grades stay drafts, so they never go live by accident.
    expect(ProductCategory::query()->published()->count())->toBe(3)
        ->and(Product::query()->count())->toBe(14)
        ->and(Product::query()->published()->count())->toBe(0)
        ->and($grade->specs)->toHaveCount(8)
        ->and($grade->keySpecs()->map->definition->pluck('key')->all())->toBe(['penetration', 'softening_point', 'ductility'])
        ->and($grade->keySpecs()->first()->displayWithUnit('en'))->toBe('60–70 0.1 mm')
        ->and($grade->packingTypes()->pluck('key')->all())->toContain('drums_180kg');
});

it('publishes the placeholder grades in local development', function () {
    app()->detectEnvironment(fn (): string => 'local');

    $this->seed([ReferenceDataSeeder::class, DemoCatalogueSeeder::class]);

    expect(Product::query()->published()->count())->toBe(14)
        ->and(Product::query()->where('slug', 'css-1')->firstOrFail()->specs->firstWhere('definition.key', 'particle_charge')?->localized('value_text', 'en')->text)->toBe('Positive');
});

it('lets every staff role see the catalogue and only some change it', function (string $role, bool $manage) {
    $user = staff($role);

    expect($user->can('viewAny', Product::class))->toBeTrue()
        ->and($user->can('create', Product::class))->toBe($manage)
        ->and($user->can('update', Product::factory()->create()))->toBe($manage);
})->with([
    ['owner', true],
    ['admin', true],
    ['editor', true],
    ['sales', false],
]);
