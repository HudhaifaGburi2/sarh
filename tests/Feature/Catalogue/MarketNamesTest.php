<?php

/*
 * Every place that names a grade's standard shows all its market names (ADR 0025).
 */

use App\Livewire\QuoteForm;
use App\Models\Product;
use App\Models\ProductCategory;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

const FOUR = ['60/70', 'ASTM D946', 'VG 30', 'IS 73', 'PG 64-22', 'AASHTO M 320', '50/70', 'EN 12591'];

function preparedBitumen(): Product
{
    fakeMediaDisk();
    Queue::fake();
    test()->artisan('sarh:products')->assertSuccessful();

    return Product::query()->where('grade_code', '60/70')->sole();
}

it('shows the four names with their standards on every page of bitumen', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);
    $grade = preparedBitumen();

    $this->get("/{$locale}/products/bitumen/60-70")->assertOk()->assertSeeInOrder(['data-market-names', ...FOUR], false)
        ->assertSee(__('catalogue.grade.names_note', [], $locale));
    $this->get("/{$locale}/products/bitumen")->assertOk()->assertSeeInOrder(['data-grade-card', 'data-market-names', ...FOUR], false);
    Livewire::test(QuoteForm::class, ['product' => $grade->id])->assertSee('ASTM D946 · IS 73 · AASHTO M 320 · EN 12591');
})->with(['ar', 'en']);

it('follows what staff write on the card, and keeps the standard of a grade without names', function () {
    $this->refreshApplicationWithLocale('en');
    $grade = preparedBitumen();
    $card = ProductCategory::query()->findOrFail($grade->category_id);
    $card->update(['choices' => array_slice($card->choices, 0, 2)]);
    expect($grade->fresh()->standards())->toBe(['ASTM D946', 'IS 73']);

    $card->update(['choices' => null]);
    expect($grade->fresh()->standards())->toBe(['ASTM D946']);
    $this->get('/en/products/bitumen/60-70')->assertOk()->assertSee('ASTM D946')->assertDontSee('data-market-names', false);
});
