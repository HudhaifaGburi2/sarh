<?php

/*
 * A driver carries whole families: bitumen, sulfur, crude oil (ADR 0024). It holds also for grades that are
 * published later, and when the catalogue is empty.
 */

use App\Drivers\DriverProfile;
use App\Enums\DriverStatus;
use App\Enums\ProductFamily;
use App\Enums\Refusal;
use App\Enums\Source;
use App\Filament\Resources\Drivers\Pages\EditDriver;
use App\Filament\Resources\Drivers\Pages\ListDrivers;
use App\Filament\Resources\Drivers\Pages\ViewDriver;
use App\Filament\Resources\ProductCategories\Pages\EditProductCategory;
use App\Loads\Eligibility;
use App\Loads\LoadBoard;
use App\Loads\LoadDrivers;
use App\Models\Driver;
use App\Models\Load;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Support\Origin;
use Livewire\Livewire;

function crudeOil(): Product
{
    sellCrudeOil();

    return Product::factory()->create(['is_published' => true, 'category_id' => ProductCategory::factory()->create(['family' => ProductFamily::CrudeOil])->id]);
}

it('shows a driver the loads of the family they carry', function () {
    $load = Load::factory()->open(2)->create(['product_id' => crudeOil()->id]);
    $theirs = driverFor($load, ['carries' => [ProductFamily::CrudeOil]]);
    $other = driverFor($load, ['carries' => [ProductFamily::Sulfur]]);
    $theirs->products()->detach();
    $other->products()->detach();
    [$theirs, $other] = [$theirs->fresh(), $other->fresh()];

    expect(LoadBoard::for($theirs)->modelKeys())->toBe([$load->id])->and(LoadBoard::for($other))->toBeEmpty()
        ->and(LoadDrivers::of($load)->pluck('id')->all())->toBe([$theirs->id])
        ->and(Eligibility::refusal($theirs, $load->fresh(), new Origin($theirs->user, Source::App)))->toBeNull()
        ->and(Eligibility::refusal($other, $load->fresh(), new Origin($other->user, Source::App))->reason)->toBe(Refusal::WrongProduct);
});

it('keeps what the app cannot show when the driver changes the rest there', function () {
    $bitumen = demoCatalogue();
    $driver = Driver::factory()->complete(DriverStatus::Approved)->create(['carries' => ProductFamily::cases()]);
    app(DriverProfile::class)->saveWork($driver, ['products' => [$bitumen->id], 'countries' => ['IRQ']]);
    // Bitumen and sulfur have grades in the app, so there the driver has just said which. Crude oil has none.
    expect($driver->fresh())->carries->all()->toBe([ProductFamily::CrudeOil])->products->modelKeys()->toBe([$bitumen->id]);

    app(DriverProfile::class)->saveWork($driver, ['products' => [], 'countries' => ['IRQ']]);
    expect($driver->fresh()->carriedNames())->toBe([ProductFamily::CrudeOil->getLabel()]);
});

it('shows staff what a driver carries, and lets them change it', function () {
    $this->actingAs(staff());
    $grade = demoCatalogue();
    $driver = Driver::factory()->complete(DriverStatus::Submitted)->create(['carries' => [ProductFamily::Bitumen, ProductFamily::CrudeOil]]);
    $driver->products()->sync([$grade->id, Product::query()->where('slug', 'paraffin-wax')->sole()->id]);
    // The grade is part of the bitumen; the wax is not.
    expect($driver->fresh()->carriedNames())->toBe(['بيتومين', 'نفط خام', 'شمع البارافين 58/60']);
    Livewire::test(ViewDriver::class, ['record' => $driver->id])->assertSee('نفط خام')->assertSee('شمع البارافين 58/60');

    Livewire::test(EditDriver::class, ['record' => $driver->id])->assertFormSet(['carries' => [ProductFamily::Bitumen, ProductFamily::CrudeOil]])
        ->fillForm(['carries' => ['sulfur']])->call('save')->assertHasNoFormErrors();
    expect($driver->fresh()->carries->all())->toBe([ProductFamily::Sulfur]);

    Livewire::test(ListDrivers::class)->filterTable('carries', 'sulfur')->assertCanSeeTableRecords([$driver])
        ->filterTable('carries', 'bitumen')->assertCanNotSeeTableRecords([$driver]);
});

it('lets staff say which product a category holds', function () {
    $this->actingAs(staff());
    $category = ProductCategory::factory()->create(['family' => null]);
    Livewire::test(EditProductCategory::class, ['record' => $category->getRouteKey()])->fillForm(['family' => 'crude_oil'])->call('save')->assertHasNoFormErrors();
    expect($category->fresh()->family)->toBe(ProductFamily::CrudeOil);
});
