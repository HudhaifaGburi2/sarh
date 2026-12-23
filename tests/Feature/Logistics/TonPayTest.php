<?php

use App\Enums\PaymentMethod;
use App\Enums\PayState;
use App\Enums\Refusal;
use App\Enums\ShipmentEventType;
use App\Enums\ShipmentStatus;
use App\Events\FeeChanged;
use App\Filament\Resources\Loads\Pages\CreateLoad;
use App\Filament\Resources\Loads\Pages\EditLoad;
use App\Filament\Resources\Shipments\Pages\ListShipments;
use App\Filament\Resources\Shipments\Pages\ViewShipment;
use App\Loads\AcceptLoad;
use App\Models\Load;
use App\Models\Product;
use App\Models\Shipment;
use App\Models\Site;
use App\Models\User;
use App\Shipments\ConfirmDelivery;
use App\Shipments\MoveShipment;
use App\Shipments\Pay\ChangeFee;
use App\Shipments\Pay\PayDriver;
use App\Shipments\Pay\TonPay;
use App\Support\Origin;
use App\WeighSlips\RecordWeighSlip;
use App\WeighSlips\SlipFacts;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;

/*
 * Pay by the ton (ADR 0020): the price of one ton times the net weight of القبان.
 */

function tonTrip(ShipmentStatus $status = ShipmentStatus::AtLoading, array $with = []): Shipment
{
    return Shipment::factory()->driven($status)->create(['planned_kg' => 34000, 'driver_rate' => 30, 'driver_fee' => 1020, ...$with]);
}

function office(): Origin
{
    return Origin::staff(User::factory()->create());
}

function scaled(Shipment $trip, int $net): void
{
    app(RecordWeighSlip::class)->confirm($trip, new SlipFacts(netKg: $net), office());
}

it('works out the pay to the cent', function (string $rate, int $kg, string $fee) {
    expect(TonPay::amount($rate, $kg))->toBe($fee);
})->with([['30', 33950, '1018.50'], ['27.50', 25110, '690.53'], ['0.01', 499, '0.00'], ['0.01', 500, '0.01'], ['45000', 33333, '1499985.00']]);

it('gives the trip the price of the load, and an estimate from the plan', function () {
    $load = Load::factory()->open()->create(['driver_rate' => '30', 'planned_kg_per_truck' => 34000]);
    expect($load->driver_fee)->toBe('1020.00');
    $driver = driverFor($load);
    openPhoneLogin();
    $this->actingAs($driver->user)->getJson('/api/v1/loads', ['Accept-Language' => 'ar'])->assertJsonPath('data.0.pay.text', '30 دولار للطن (نحو 1,020 دولار)');
    app(AcceptLoad::class)($load, $driver, asDriver($driver));
    $trip = Shipment::query()->sole();

    expect($trip->only('driver_rate', 'driver_fee'))->toBe(['driver_rate' => '30.00', 'driver_fee' => '1020.00'])->and($trip->isFeeEstimated())->toBeTrue();
    scaled($trip, 33950);
    expect($trip->refresh()->driver_fee)->toBe('1018.50')->and($trip->isFeeEstimated())->toBeFalse()
        ->and($trip->events()->where('type', ShipmentEventType::Fee)->sole()->note)->toBe('1,018.50 USD = 30 USD × 33,950 كغم');
    $this->getJson('/api/v1/me/trip', ['Accept-Language' => 'ar'])->assertJsonPath('data.pay.text', '1,018.50 دولار (30 دولار للطن)');
});

it('leaves a trip with one amount alone', function () {
    $trip = tonTrip(with: ['driver_rate' => null, 'driver_fee' => 1250]);
    scaled($trip, 30000);
    expect($trip->refresh()->driver_fee)->toBe('1250.00');
});

it('tells the driver of a corrected weight, not of the first one', function () {
    Event::fake([FeeChanged::class]);
    $trip = tonTrip();
    scaled($trip, 33950);
    Event::assertNotDispatched(FeeChanged::class);
    scaled($trip, 33900);
    Event::assertDispatchedTimes(FeeChanged::class, 1);
});

it('settles what was paid before against the new amount', function (int $net, PayState $state, string $left) {
    $trip = tonTrip(ShipmentStatus::Delivered);
    app(PayDriver::class)($trip, '900', PaymentMethod::Cash, now(), office());
    scaled($trip, $net);

    expect($trip->refresh()->payState())->toBe($state)->and($trip->unpaid())->toBe($left)
        ->and(Shipment::query()->payDue()->count())->toBe($state === PayState::Part ? 1 : 0);
})->with(['some is left' => [33950, PayState::Part, '118.50'], 'exactly' => [30000, PayState::Paid, '0.00'], 'paid too much' => [29000, PayState::Paid, '-30.00']]);

it('closes a trip by the ton only when it was weighed', function () {
    $trip = tonTrip();
    giveCertificate($trip);
    $trip->refresh()->update(['status' => ShipmentStatus::Arrived]);
    app(ConfirmDelivery::class)($trip->refresh(), office(), 33900, true);
    $close = fn () => app(MoveShipment::class)($trip->refresh(), ShipmentStatus::Closed, office());

    expect(refusal($close))->toBe(Refusal::NeedsWeight);
    scaled($trip, 33950);
    expect(refusal($close))->toBeNull()->and($trip->refresh()->status)->toBe(ShipmentStatus::Closed);
});

it('changes the price of a ton, or to one amount and back', function () {
    $trip = tonTrip();
    app(ChangeFee::class)($trip, '32', 'USD', office(), 'طريق أطول', byTon: true);
    expect($trip->refresh()->only('driver_rate', 'driver_fee'))->toBe(['driver_rate' => '32.00', 'driver_fee' => '1088.00']);
    app(ChangeFee::class)($trip, '1000', 'USD', office(), 'اتفاق');
    expect($trip->refresh()->only('driver_rate', 'driver_fee'))->toBe(['driver_rate' => null, 'driver_fee' => '1000.00']);
    scaled($trip, 33950);
    app(ChangeFee::class)($trip, '32', 'USD', office(), 'اتفاق', byTon: true);
    expect($trip->refresh()->driver_fee)->toBe('1086.40');
});

it('is chosen in the office, on loads and on trips', function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $admin = staff('admin');
    $admin->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
    $this->actingAs($admin);
    $fields = [
        'product_id' => Product::factory()->create()->id, 'loading_site_id' => Site::factory()->create()->id, 'destination_site_id' => Site::factory()->create(['country_iso3' => 'JOR'])->id,
        'trucks_needed' => 2, 'planned_kg_per_truck' => '34', 'loading_from' => now()->addDays(3)->toDateString(), 'loading_to' => now()->addDays(4)->toDateString(),
    ];
    Livewire::test(CreateLoad::class)->assertSchemaStateSet(['pay_by' => 'ton'])->fillForm([...$fields, 'driver_rate' => '٢٧٫٥'])->call('create')->assertHasNoFormErrors();
    $load = Load::query()->sole();
    expect($load->only('driver_rate', 'driver_fee'))->toBe(['driver_rate' => '27.50', 'driver_fee' => '935.00']);

    Livewire::test(EditLoad::class, ['record' => $load->id])->fillForm(['pay_by' => 'trip'])->fillForm(['driver_fee' => '1,100'])->call('save')->assertHasNoFormErrors();
    expect($load->refresh()->only('driver_rate', 'driver_fee'))->toBe(['driver_rate' => null, 'driver_fee' => '1100.00']);

    $trip = tonTrip(ShipmentStatus::Delivered);
    Livewire::test(ListShipments::class)->set('activeTab', 'to_weigh')->assertCanSeeTableRecords([$trip]);
    Livewire::test(ViewShipment::class, ['record' => $trip->tracking_no])->assertSeeHtml('data-by-ton="estimate"')
        ->callAction(TestAction::make('pay_fee')->schemaComponent('pay-section', 'infolist'), ['pay_by' => 'ton', 'fee' => '31', 'currency' => 'USD', 'reason' => 'اتفاق'])->assertHasNoActionErrors();
    expect($trip->refresh()->only('driver_rate', 'driver_fee'))->toBe(['driver_rate' => '31.00', 'driver_fee' => '1054.00']);
});
