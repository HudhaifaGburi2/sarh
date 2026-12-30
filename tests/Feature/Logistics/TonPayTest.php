<?php

use App\Enums\PaymentMethod;
use App\Enums\PayState;
use App\Enums\Refusal;
use App\Enums\ShipmentEventType;
use App\Enums\ShipmentStatus;
use App\Enums\TrucksBy;
use App\Events\FeeChanged;
use App\Filament\Resources\FactoryAccounts\Pages\ListFactoryAccounts;
use App\Filament\Resources\FactoryAccounts\Pages\ViewFactoryAccount;
use App\Filament\Resources\FactoryAccounts\RelationManagers\PaymentsRelationManager;
use App\Filament\Resources\FactoryAccounts\RelationManagers\TripsRelationManager;
use App\Filament\Resources\Loads\Pages\CreateLoad;
use App\Filament\Resources\Loads\Pages\EditLoad;
use App\Filament\Resources\Shipments\Pages\ListShipments;
use App\Filament\Resources\Shipments\Pages\ViewShipment;
use App\Loads\AcceptLoad;
use App\Models\Load;
use App\Models\Order;
use App\Models\Product;
use App\Models\Shipment;
use App\Models\Site;
use App\Models\User;
use App\Shipments\ConfirmDelivery;
use App\Shipments\MoveShipment;
use App\Shipments\Pay\ChangeFee;
use App\Shipments\Pay\FactoryAccount;
use App\Shipments\Pay\FactoryPrice;
use App\Shipments\Pay\PayDriver;
use App\Shipments\Pay\PayFactory;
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

function payOffice(): Origin
{
    return Origin::staff(User::factory()->create());
}

function scaled(Shipment $trip, int $net): void
{
    app(RecordWeighSlip::class)->confirm($trip, new SlipFacts(netKg: $net), payOffice());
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
        ->and($trip->events()->where('type', ShipmentEventType::Fee)->sole()->note)->toBe("\u{2066}1,018.50 USD\u{2069} = \u{2066}30 USD\u{2069} × 33,950 كغم");
    $this->getJson('/api/v1/me/trip', ['Accept-Language' => 'ar'])->assertJsonPath('data.pay.text', '1,018.50 دولار (30 دولار للطن)');
});

it('leaves a trip with one amount alone', function () {
    $trip = tonTrip(with: ['driver_rate' => null, 'driver_fee' => 1250]);
    scaled($trip, 30000);
    expect($trip->refresh()->driver_fee)->toBe('1250.00');
});

it('pays the factory but no driver when the trader brings the trucks', function () {
    $order = Order::factory()->create(['trucks_by' => TrucksBy::Trader]);
    $load = Load::factory()->create(['order_id' => $order->id, 'driver_rate' => 30, 'factory_rate' => 200]);
    expect($load->refresh()->only(['driver_rate', 'driver_fee', 'factory_rate']))->toBe(['driver_rate' => null, 'driver_fee' => null, 'factory_rate' => '200.00']);

    $trip = tonTrip(with: ['order_id' => $order->id, 'factory_rate' => 200]);
    scaled($trip, 33950);
    expect($trip->refresh()->only(['driver_rate', 'driver_fee', 'factory_due']))->toBe(['driver_rate' => null, 'driver_fee' => null, 'factory_due' => '6790.00'])
        ->and($trip->isFeeEstimated())->toBeFalse()
        ->and(refusal(fn () => app(ChangeFee::class)($trip, '30', 'USD', payOffice(), 'x', true)))->toBe(Refusal::TraderPays);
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
    app(PayDriver::class)($trip, '900', PaymentMethod::Cash, now(), payOffice());
    scaled($trip, $net);

    expect($trip->refresh()->payState())->toBe($state)->and($trip->unpaid())->toBe($left)
        ->and(Shipment::query()->payDue()->count())->toBe($state === PayState::Part ? 1 : 0);
})->with(['some is left' => [33950, PayState::Part, '118.50'], 'exactly' => [30000, PayState::Paid, '0.00'], 'paid too much' => [29000, PayState::Paid, '-30.00']]);

it('closes a trip by the ton only when it was weighed', function () {
    $trip = tonTrip();
    giveCertificate($trip);
    $trip->refresh()->update(['status' => ShipmentStatus::Arrived]);
    app(ConfirmDelivery::class)($trip->refresh(), payOffice(), 33900, true);
    $close = fn () => app(MoveShipment::class)($trip->refresh(), ShipmentStatus::Closed, payOffice());

    expect(refusal($close))->toBe(Refusal::NeedsWeight);
    scaled($trip, 33950);
    expect(refusal($close))->toBeNull()->and($trip->refresh()->status)->toBe(ShipmentStatus::Closed);
});

it('changes the price of a ton, or to one amount and back', function () {
    $trip = tonTrip();
    app(ChangeFee::class)($trip, '32', 'USD', payOffice(), 'طريق أطول', byTon: true);
    expect($trip->refresh()->only('driver_rate', 'driver_fee'))->toBe(['driver_rate' => '32.00', 'driver_fee' => '1088.00']);
    app(ChangeFee::class)($trip, '1000', 'USD', payOffice(), 'اتفاق');
    expect($trip->refresh()->only('driver_rate', 'driver_fee'))->toBe(['driver_rate' => null, 'driver_fee' => '1000.00']);
    scaled($trip, 33950);
    app(ChangeFee::class)($trip, '32', 'USD', payOffice(), 'اتفاق', byTon: true);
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

it('works out what the factory gets, with the iron off for the factory alone', function () {
    $site = Site::factory()->create();
    $trip = tonTrip(with: ['loading_site_id' => $site->id, 'factory_rate' => '320']);
    expect(FactoryAccount::of($site))->due->toBe('0.00')->open->toBe(0);
    app(FactoryPrice::class)($trip, '320', 850, payOffice());
    scaled($trip, 25100);
    $trip->refresh();

    // 24,250 kg count for the factory, 25,100 for the driver.
    expect($trip->factory_due)->toBe('7760.00')->and($trip->driver_fee)->toBe('753.00')->and($trip->loadedKg())->toBe(25100);
    scaled($trip, 25000);
    expect($trip->refresh()->factory_due)->toBe('7728.00')
        ->and(refusal(fn () => app(FactoryPrice::class)($trip, '320', 25000, payOffice())))->toBe(Refusal::LessTooHeavy);

    $payment = app(PayFactory::class)($site, '10000', PaymentMethod::Transfer, now(), payOffice());
    expect(FactoryAccount::of($site)->left())->toBe('-2272.00');
    app(PayFactory::class)->void($payment, payOffice(), 'خطأ');
    expect(FactoryAccount::of($site)->left())->toBe('7728.00');
    $trip->update(['status' => ShipmentStatus::Cancelled]);
    expect(FactoryAccount::of($site)->due)->toBe('0.00');
});

it('counts a payment that was sent twice once', function () {
    $site = Site::factory()->create();
    $by = Origin::staff(User::factory()->create(), 'twice');
    foreach ([1, 2] as $_) {
        app(PayFactory::class)($site, '500', PaymentMethod::Cash, now(), $by);
    }
    expect($site->payments()->count())->toBe(1);
});

it('never tells a driver, a customer or the factory the factory\'s price', function () {
    openPhoneLogin();
    $load = Load::factory()->open()->create(['factory_rate' => '321.77', 'driver_rate' => '30']);
    $driver = driverFor($load);
    $this->actingAs($driver->user);
    expect($this->getJson('/api/v1/loads')->content())->not->toContain('321');
    app(AcceptLoad::class)($load, $driver, asDriver($driver));
    $trip = Shipment::query()->sole();
    expect($trip->factory_rate)->toBe('321.77')->and($this->getJson('/api/v1/me/trip')->content())->not->toContain('321');
    scaled($trip, 34000);
    expect($this->getJson('/api/v1/me/trip')->content())->not->toContain('10,940')
        ->and($trip->events()->pluck('note')->implode(' '))->not->toContain('321');
});

it('shows the accounts of factories in the office, and takes payments there', function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $admin = staff('admin');
    $admin->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
    $this->actingAs($admin);
    $site = Site::factory()->create();
    $trip = tonTrip(ShipmentStatus::Loaded, ['loading_site_id' => $site->id]);
    Livewire::test(ViewShipment::class, ['record' => $trip->tracking_no])->assertSeeHtml('data-factory="open"')
        ->callAction(TestAction::make('factory_price')->schemaComponent('factory-section', 'infolist'), ['factory_rate' => '٣٢٠', 'less' => '850'])->assertHasNoActionErrors();
    scaled($trip, 25100);
    Livewire::test(ViewShipment::class, ['record' => $trip->tracking_no])->assertSeeHtml('data-factory="known"')->assertSee('7,760 USD')->assertSee('24,250');

    Livewire::test(ListFactoryAccounts::class)->assertCanSeeTableRecords([$site])->assertSee('7,760 USD')
        ->callAction(TestAction::make('factory_pay')->table($site), ['amount' => '5,000', 'method' => PaymentMethod::Transfer->value, 'paid_on' => now()->toDateString()])->assertHasNoActionErrors();
    Livewire::test(ViewFactoryAccount::class, ['record' => $site->id])->assertOk()->assertSee('2,760 USD');
    Livewire::test(TripsRelationManager::class, ['ownerRecord' => $site, 'pageClass' => ViewFactoryAccount::class])->assertCanSeeTableRecords([$trip]);
    $payment = $site->payments()->sole();
    Livewire::test(PaymentsRelationManager::class, ['ownerRecord' => $site, 'pageClass' => ViewFactoryAccount::class])->assertCanSeeTableRecords([$payment])
        ->callAction(TestAction::make('void')->table($payment), ['reason' => 'خطأ'])->assertHasNoActionErrors();
    expect($payment->refresh()->isVoid())->toBeTrue();
});
