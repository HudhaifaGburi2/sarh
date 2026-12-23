<?php

use App\Enums\PaymentMethod;
use App\Enums\ShipmentPaperKind;
use App\Enums\ShipmentStatus;
use App\Filament\Pages\ManageLogisticsSettings;
use App\Filament\Resources\DriverPayments\DriverPaymentResource;
use App\Filament\Resources\DriverPayments\Pages\ListDriverPayments;
use App\Filament\Resources\Shipments\Pages\CreateShipment;
use App\Filament\Resources\Shipments\Pages\ListShipments;
use App\Filament\Resources\Shipments\Pages\ViewShipment;
use App\Filament\Resources\Shipments\ShipmentResource;
use App\Models\DriverPayment;
use App\Models\Shipment;
use App\Models\ShipmentPaper;
use App\Models\User;
use App\Settings\LogisticsSettings;
use App\Shipments\CancelShipment;
use App\Shipments\ConfirmDelivery;
use App\Shipments\MoveShipment;
use App\Shipments\Pay\ChangeFee;
use App\Shipments\Pay\PayDriver;
use App\Support\Origin;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Storage::fake(ShipmentPaper::DISK);
    fakePaperReader();
    $this->admin = staff('admin');
    $this->admin->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
    $this->actingAs($this->admin);
});

/** @param array<string, mixed> $with */
function arrivedTrip(ShipmentStatus $status = ShipmentStatus::Arrived, array $with = []): Shipment
{
    $trip = Shipment::factory()->driven(ShipmentStatus::AtLoading)->create(['driver_fee' => 1250, ...$with]);
    giveCertificate($trip);
    $trip->refresh()->update(['status' => $status]);

    return $trip->refresh();
}

function inSection(string $action, string $section): TestAction
{
    return TestAction::make($action)->schemaComponent("{$section}-section", 'infolist');
}

function shipmentPage(Shipment $trip): mixed
{
    return Livewire::test(ViewShipment::class, ['record' => $trip->tracking_no]);
}

it('confirms the delivery from the shipment page, in Arabic digits too', function () {
    $trip = arrivedTrip();
    shipmentPage($trip)
        ->callAction(inSection('delivery_confirm', 'delivery'), ['received_kg' => '٣٣٫٩', 'seals_intact' => 1])->assertHasNoFormErrors()
        ->assertSee('33.9')->assertSee(__('shipments.delivery.shortage', ['kg' => '100', 'percent' => '0.29']))->assertDontSee(__('shipments.delivery.too_short'));
    expect($trip->refresh()->only('status', 'received_kg', 'seals_intact', 'delivery_confirmed_by'))
        ->toBe(['status' => ShipmentStatus::Delivered, 'received_kg' => 33900, 'seals_intact' => true, 'delivery_confirmed_by' => $this->admin->id]);

    shipmentPage($trip)
        ->callAction(inSection('delivery_confirm', 'delivery'), ['received_kg' => '30', 'seals_intact' => 0, 'delivery_note' => ''])->assertHasFormErrors(['delivery_note' => 'required']);
    shipmentPage($trip)
        ->callAction(inSection('delivery_confirm', 'delivery'), ['received_kg' => '30', 'seals_intact' => 0, 'delivery_note' => 'سيل مكسور'])->assertHasNoFormErrors()
        ->assertSee(__('shipments.delivery.too_short'));
    expect($trip->refresh()->received_kg)->toBe(30000);

    shipmentPage($trip)->callAction('move', ['status' => ShipmentStatus::Closed->value])->assertHasNoFormErrors();
    expect($trip->refresh()->status)->toBe(ShipmentStatus::Closed);
    shipmentPage($trip)->assertActionDoesNotExist(inSection('delivery_confirm', 'delivery'))->assertActionDoesNotExist(inSection('delivery_receipt', 'delivery'));
});

it('adds the photo of a receipt that came another way', function () {
    $trip = arrivedTrip(ShipmentStatus::InTransit);
    shipmentPage($trip)->callAction(inSection('delivery_receipt', 'delivery'), ['file' => UploadedFile::fake()->image('r.jpg', 900, 1200)])->assertHasNoFormErrors();
    $paper = $trip->refresh()->paper(ShipmentPaperKind::Receipt);

    expect($trip->status)->toBe(ShipmentStatus::Delivered)->and($paper)->not->toBeNull();
    $this->get(route('filament.admin.shipment-paper', $paper))->assertOk();
    $this->actingAs(staff('editor'))->get(route('filament.admin.shipment-paper', $paper))->assertForbidden();
});

it('records payments, voids one and changes the fee', function () {
    $trip = arrivedTrip(ShipmentStatus::Delivered);
    shipmentPage($trip)
        ->callAction(inSection('pay_pay', 'pay'), ['amount' => '١٬٠٠٠', 'method' => PaymentMethod::Transfer->value, 'reference' => 'TR-9', 'paid_on' => now('Asia/Baghdad')->toDateString()])->assertHasNoFormErrors()
        ->assertSee('1,000 USD')->assertSee('250 USD');
    $payment = $trip->payments()->sole();
    expect($payment->only('amount', 'currency', 'method', 'reference', 'created_by'))
        ->toBe(['amount' => '1000.00', 'currency' => 'USD', 'method' => PaymentMethod::Transfer, 'reference' => 'TR-9', 'created_by' => $this->admin->id]);

    // More than is left, or no amount at all, does not get through.
    foreach (['300', '-5', '0', 'abc', '1.234', '2,50'] as $amount) {
        shipmentPage($trip)->callAction(inSection('pay_pay', 'pay'), ['amount' => $amount, 'method' => PaymentMethod::Cash->value, 'paid_on' => now()->toDateString()]);
    }
    expect(DriverPayment::query()->count())->toBe(1);

    shipmentPage($trip)->callAction(inSection('pay_fee', 'pay'), ['fee' => '1500.50', 'currency' => 'USD', 'reason' => 'انتظار'])->assertHasNoFormErrors();
    expect($trip->refresh()->unpaid())->toBe('500.50');

    shipmentPage($trip)->callAction(inSection('pay_void', 'pay'), ['payment' => $payment->id, 'reason' => 'خطأ'])->assertHasNoFormErrors()->assertSee('خطأ');
    expect($payment->refresh()->isVoid())->toBeTrue()->and($trip->refresh()->driver_paid)->toBe('0.00');
    shipmentPage($trip)->assertActionDoesNotExist(inSection('pay_void', 'pay'));
});

it('does not offer the whole fee for a trip that was cancelled', function () {
    $trip = arrivedTrip(ShipmentStatus::InTransit);
    app(PayDriver::class)($trip, '250', PaymentMethod::Cash, now(), Origin::staff($this->admin));
    app(CancelShipment::class)($trip, Origin::staff($this->admin), 'عطل');

    shipmentPage($trip)->assertDontSee('1,000 USD')->mountAction(inSection('pay_pay', 'pay'))->assertSchemaStateSet(['amount' => null])
        ->assertMountedActionModalDontSee('1,000 USD')->assertMountedActionModalDontSee(__('pay.hints.advance'));
});

it('does not write dollars as dinars when the fee\'s currency changed behind an open form', function () {
    $trip = arrivedTrip(ShipmentStatus::Delivered);
    $page = shipmentPage($trip)->mountAction(inSection('pay_pay', 'pay'));
    app(ChangeFee::class)($trip, '1500000', 'IQD', Origin::staff($this->admin), 'بالدينار');
    $page->callMountedAction()->assertNotified(__('refusals.other_currency', ['currency' => 'IQD']));
    expect(DriverPayment::query()->count())->toBe(0);

    shipmentPage($trip)->mountAction(inSection('pay_pay', 'pay'))->callMountedAction()->assertHasNoFormErrors();
    expect($trip->payments()->sole()->only('amount', 'currency'))->toBe(['amount' => '1500000.00', 'currency' => 'IQD']);
});

it('offers the way the driver wants to be paid, in full only for who may see it', function () {
    $trip = arrivedTrip(ShipmentStatus::Delivered);
    $driver = $trip->driver;
    $driver->update(['pay_method' => PaymentMethod::Card, 'pay_changed_at' => now()->subDays(3)]);
    $driver->privateDetails()->updateOrCreate([], ['pay_account' => '4000000000000123']);
    $seen = fn (): int => Activity::query()->where('event', 'viewed_pay_account')->count();

    // The page itself does not show it.
    shipmentPage($trip)->assertDontSee('4000000000000123');
    expect($seen())->toBe(0);
    shipmentPage($trip)->mountAction(inSection('pay_pay', 'pay'))->assertSchemaStateSet(['method' => PaymentMethod::Card, 'account' => '4000000000000123', 'amount' => '1250'])
        ->assertMountedActionModalSee(__('pay.hints.wish', ['method' => __('pay.method.card')]))->assertMountedActionModalSee(__('pay.hints.changed', ['date' => now()->subDays(3)->setTimezone('Asia/Baghdad')->format('Y-m-d')]))
        ->fillForm(['amount' => '1250'])->callMountedAction()->assertHasNoFormErrors();
    expect($seen())->toBe(1)->and($trip->payments()->sole()->method)->toBe(PaymentMethod::Card)->and(json_encode($trip->payments()->sole()))->not->toContain('4000000000000123');

    // Without that permission: its end is enough to compare, and nothing is logged.
    $manager = staff('admin');
    $manager->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
    Gate::before(fn (User $user, string $ability): ?bool => $ability === 'viewPrivate' ? false : null);
    $this->actingAs($manager);
    $driver->update(['pay_changed_at' => now()->subMonth()]);
    $next = arrivedTrip(ShipmentStatus::Delivered);
    $next->update(['driver_id' => $driver->id]);
    shipmentPage($next)->mountAction(inSection('pay_pay', 'pay'))->assertSchemaStateSet(['account' => '••••0123'])->assertDontSee('4000000000000123')->assertMountedActionModalDontSee('4000000000000123')
        ->assertMountedActionModalSee(__('pay.hints.wish', ['method' => __('pay.method.card')]))->assertMountedActionModalDontSee('اتصل به قبل الدفع');
    expect($seen())->toBe(1);
});

it('sorts shipments by what the office has to do', function () {
    $confirm = fn (Shipment $trip): Shipment => app(ConfirmDelivery::class)($trip, Origin::staff($this->admin), 34000, true);
    $live = arrivedTrip(ShipmentStatus::AtBorder);
    $toConfirm = arrivedTrip(ShipmentStatus::Delivered, ['driver_fee' => null]);
    $toClose = $confirm(arrivedTrip());
    app(PayDriver::class)($toClose, '1250', PaymentMethod::Cash, now(), Origin::staff($this->admin));
    $closedUnpaid = $confirm(arrivedTrip());
    app(MoveShipment::class)($closedUnpaid, ShipmentStatus::Closed, Origin::staff($this->admin));

    foreach (['live' => $live, 'to_confirm' => $toConfirm, 'pay_due' => $closedUnpaid, 'to_close' => $toClose] as $tab => $trip) {
        Livewire::test(ListShipments::class)->set('activeTab', $tab)->assertCanSeeTableRecords([$trip])->assertCountTableRecords(1);
    }
    Livewire::test(ListShipments::class)->assertCountTableRecords(4);
});

it('lists every payment and adds up each currency alone, without the voided ones', function () {
    $by = Origin::staff($this->admin);
    app(PayDriver::class)(arrivedTrip(), '1000', PaymentMethod::Cash, now()->subDays(40), $by);
    app(PayDriver::class)(arrivedTrip(), '200', PaymentMethod::Cash, now(), $by);
    app(PayDriver::class)(arrivedTrip(with: ['driver_fee' => 1500000, 'driver_fee_currency' => 'IQD']), '1500000', PaymentMethod::Card, now(), $by);
    $void = app(PayDriver::class)(arrivedTrip(), '77', PaymentMethod::Cash, now(), $by);
    $void->update(['voided_at' => now()]);

    Livewire::test(ListDriverPayments::class)->assertCountTableRecords(4)->assertSee('1,200 USD')->assertSee('1,500,000 IQD')
        ->filterTable('paid_on', ['from' => now()->subDay()->toDateString()])->assertCountTableRecords(3)
        ->filterTable('voided_at', false)->assertCountTableRecords(2);

    $this->actingAs(staff('sales'))->get(DriverPaymentResource::getUrl())->assertOk();
    $this->actingAs(staff('editor'))->get(DriverPaymentResource::getUrl())->assertForbidden();
});

it('lets sales look at pay and delivery, not change them', function () {
    $trip = arrivedTrip();
    $sales = staff('sales');
    $sales->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
    $this->actingAs($sales)->get(ShipmentResource::getUrl('view', ['record' => $trip]))->assertOk();
    shipmentPage($trip)->assertActionDoesNotExist(inSection('pay_pay', 'pay'))->assertActionDoesNotExist(inSection('delivery_confirm', 'delivery'));
});

it('keeps the shortage that is allowed as a setting', function () {
    $this->actingAs(tap(staff('owner'), fn (User $owner) => $owner->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save()));
    Livewire::test(ManageLogisticsSettings::class)->fillForm(['shortage_percent' => 0.25])->call('save')->assertHasNoFormErrors();
    expect(app(LogisticsSettings::class)->refresh()->shortage_percent)->toBe(0.25);
});

it('saves the fee of a new shipment as it was typed, and refuses what can be read in two ways', function (string $typed, ?string $saved) {
    $trip = Shipment::factory()->make();
    $page = Livewire::test(CreateShipment::class)->fillForm([
        ...$trip->only('product_id', 'loading_site_id', 'destination_site_id'), 'planned_kg' => '34', 'planned_loading_on' => now()->addDays(3)->toDateString(), 'pay_by' => 'trip', 'driver_fee' => $typed,
    ])->call('create');

    $saved === null ? $page->assertHasFormErrors(['driver_fee']) : $page->assertHasNoFormErrors();
    expect(Shipment::query()->first()?->driver_fee)->toBe($saved);
})->with([['1.250', null], ['12,50', null], ['0.005', null], ['-1', null], ['100000001', null], ['١٬٢٥٠٫٥', '1250.50'], ['1,250', '1250.00'], ['0', '0.00']]);
