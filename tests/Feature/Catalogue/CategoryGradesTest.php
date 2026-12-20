<?php

use App\Livewire\CategoryGrades;
use App\Models\Product;
use App\Models\ProductCategory;
use Database\Seeders\ReferenceDataSeeder;
use Livewire\Livewire;

/** Four grades: two standards, three packing types, two origins. */
function gradeGrid(): ProductCategory
{
    test()->seed(ReferenceDataSeeder::class);
    $category = ProductCategory::factory()->create(['slug' => 'bitumen']);

    $grades = [
        ['b-60-70', '60/70', 'ASTM D946', ['drums_180kg', 'bulk_truck'], ['ar' => 'العراق', 'en' => 'Iraq'], 100, true],
        ['b-80-100', '80/100', 'ASTM D946', ['drums_180kg'], ['ar' => 'العراق', 'en' => 'Iraq'], 500, false],
        ['b-40-50', '40/50', 'EN 12591', ['bitubag'], ['ar' => 'إيران', 'en' => 'Iran'], 25, false],
        ['b-pg', 'PG 64-22', 'EN 12591', ['bulk_truck'], ['ar' => 'إيران', 'en' => 'Iran'], 250, false],
    ];

    foreach ($grades as $sort => [$slug, $code, $standard, $packing, $origin, $moq, $featured]) {
        Product::factory()->for($category, 'category')->create([
            'slug' => $slug, 'grade_code' => $code, 'standard' => $standard, 'packing_options' => $packing,
            'origin' => $origin, 'min_order_mt' => $moq, 'is_featured' => $featured, 'sort' => $sort,
            'name' => ['ar' => "بيتومين {$code}", 'en' => "Bitumen {$code}"],
        ]);
    }

    Product::factory()->for($category, 'category')->unpublished()->create(['slug' => 'b-draft', 'grade_code' => 'DRAFT']);

    return $category;
}

it('shows every published grade with chips and counts', function () {
    $this->refreshApplicationWithLocale('en');
    $category = gradeGrid();

    Livewire::test(CategoryGrades::class, ['category' => $category])
        ->assertViewHas('total', 4)
        ->assertSee('4 grades')
        ->assertSeeHtml('data-facet="standard" data-value="astm-d946"')
        ->assertSeeHtml('data-facet="origin" data-value="iran"')
        ->assertSeeHtml('data-facet="packing" data-value="bitubag"')
        ->assertDontSee('DRAFT');
});

it('combines chips: OR within a facet, AND across facets', function () {
    $this->refreshApplicationWithLocale('en');
    $category = gradeGrid();

    $component = Livewire::test(CategoryGrades::class, ['category' => $category])
        ->call('toggle', 'standard', 'en-12591')
        ->assertSet('standard', ['en-12591'])
        ->assertSee('2 grades')
        ->assertSee('40/50')
        ->assertDontSee('80/100');

    // Adding a packing chip narrows within the standard.
    $component->call('toggle', 'packing', 'bulk_truck')
        ->assertSee('1 grade')
        ->assertSee('PG 64-22')
        ->assertDontSee('40/50');

    // A second packing chip widens again (OR inside the facet).
    $component->call('toggle', 'packing', 'bitubag')
        ->assertSee('2 grades');

    // Toggling off and clearing.
    $component->call('toggle', 'packing', 'bitubag')
        ->assertSet('packing', ['bulk_truck'])
        ->call('clear')
        ->assertSet('standard', [])
        ->assertSet('packing', [])
        ->assertSee('4 grades');
});

it('reads the filters from the query string and ignores unknown values', function () {
    $this->refreshApplicationWithLocale('en');
    $category = gradeGrid();

    Livewire::withQueryParams(['origin' => ['iraq', 'atlantis'], 'sort' => 'moq'])
        ->test(CategoryGrades::class, ['category' => $category])
        ->assertSet('origin', ['iraq', 'atlantis'])
        ->assertSee('2 grades')
        ->assertSeeHtmlInOrder(['60/70', '80/100']);
});

it('sorts by featured, name and minimum order', function () {
    $this->refreshApplicationWithLocale('en');
    $category = gradeGrid();

    Livewire::test(CategoryGrades::class, ['category' => $category])
        ->assertSeeHtmlInOrder(['60/70', '80/100', '40/50', 'PG 64-22'])
        ->set('sort', 'moq')
        ->assertSeeHtmlInOrder(['40/50', '60/70', 'PG 64-22', '80/100'])
        ->set('sort', 'name')
        ->assertSeeHtmlInOrder(['40/50', '60/70', '80/100', 'PG 64-22'])
        ->set('sort', 'nonsense')
        ->assertSet('sort', 'featured');
});

it('refuses an unknown facet and keeps the locked properties', function () {
    $this->refreshApplicationWithLocale('en');
    $category = gradeGrid();

    $component = Livewire::test(CategoryGrades::class, ['category' => $category])
        ->call('toggle', 'categoryId', '1')
        ->assertSee('4 grades');

    expect(fn () => $component->set('includeDrafts', true))->toThrow(Exception::class);
});

it('shows drafts to staff previewing the category', function () {
    $this->refreshApplicationWithLocale('en');
    $category = gradeGrid();

    Livewire::test(CategoryGrades::class, ['category' => $category, 'includeDrafts' => true])
        ->assertSee('DRAFT')
        ->assertViewHas('total', 5);
});

it('explains an empty result and offers to clear it', function () {
    $this->refreshApplicationWithLocale('ar');
    $category = gradeGrid();

    Livewire::test(CategoryGrades::class, ['category' => $category])
        ->call('toggle', 'standard', 'en-12591')
        ->call('toggle', 'origin', 'iraq')
        ->assertSee(__('catalogue.filter.empty_title'))
        ->assertSee(__('catalogue.filter.clear'));
});
