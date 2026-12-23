<?php

use App\Enums\LoadStatus;
use App\Enums\OrderStatus;
use App\Enums\Refusal;
use App\Enums\ShipmentStatus;
use App\Filament\Resources\Loads\Pages\CreateLoad;
use App\Filament\Resources\Loads\Pages\EditLoad;
use App\Filament\Resources\Loads\Pages\ViewLoad;
use App\Filament\Resources\Orders\Pages\EditOrder;
use App\Loads\AcceptLoad;
use App\Loads\JoinWaitingList;
use App\Loads\RunLoad;
use App\Models\Load;
use App\Models\Order;
use App\Models\Organization;
use App\Models\Shipment;
use App\Models\User;
use App\Support\Origin;
use App\Support\Weight;
use Filament\Facades\Filament;
use Livewire\Livewire;

/** Loads and orders at their edges: what staff change after the announcement, and late in its life. */
beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->travelTo('2027-03-10 09:00:00');
});

function loadsOffice(): User
{
    $user = staff('admin');
    $user->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
    test()->actingAs($user);

    return $user;
}

it('asks for papers that last until the end of loading', function () {
    $load = Load::factory()->open()->create(['loading_from' => '2027-03-11', 'loading_to' => '2027-03-20']);
    $ends = driverFor($load, ['licence_expires_on' => '2027-03-19']);
    $lasts = driverFor($load, ['licence_expires_on' => '2027-03-20']);

    expect(refusal(fn () => app(AcceptLoad::class)($load, $ends, asDriver($ends))))->toBe(Refusal::ExpiredDocument)
        ->and(refusal(fn () => app(AcceptLoad::class)($load, $ends, Origin::staff(User::factory()->create()))))->toBe(Refusal::ExpiredDocument)
        ->and(refusal(fn () => app(AcceptLoad::class)($load, $lasts, asDriver($lasts))))->toBeNull();
});

it('does not open a load again to end before its loading begins', function () {
    loadsOffice();
    $load = Load::factory()->open()->create(['loading_from' => '2027-03-13', 'loading_to' => '2027-03-15']);
    app(RunLoad::class)->close($load);

    Livewire::test(ViewLoad::class, ['record' => $load->id])
        ->callAction('reopen', ['loading_to' => '2027-03-12'])->assertHasFormErrors(['loading_to' => __('loads.errors.window')])
        ->setActionData(['loading_to' => '2027-03-13'])->callMountedAction()->assertHasNoFormErrors();
    expect($load->refresh()->status)->toBe(LoadStatus::Open);
});

it('makes a scheduled load a draft again when its time is taken away', function () {
    loadsOffice();
    $load = Load::factory()->create(['publish_at' => now()->addDay()]);
    app(RunLoad::class)->publish($load);

    // Another time is still a time.
    Livewire::test(EditLoad::class, ['record' => $load->id])->fillForm(['publish_at' => '2027-03-11 15:00'])->call('save')->assertHasNoFormErrors();
    expect($load->refresh()->status)->toBe(LoadStatus::Scheduled);

    Livewire::test(EditLoad::class, ['record' => $load->id])->fillForm(['publish_at' => null])->call('save')->assertHasNoFormErrors();
    expect($load->refresh()->status)->toBe(LoadStatus::Draft);
    Livewire::test(ViewLoad::class, ['record' => $load->id])->callAction('publish');
    expect($load->refresh()->status)->toBe(LoadStatus::Open);
});

it('does not take the driver of a deleted company for an independent one', function () {
    $load = Load::factory()->open()->create();
    $company = Organization::factory()->carrier()->create();
    $driver = driverFor($load, ['organization_id' => $company->id]);
    $company->delete();

    expect(refusal(fn () => app(AcceptLoad::class)($load, $driver->refresh(), asDriver($driver))))->toBe(Refusal::NotApproved);
    $company->restore();
    expect(refusal(fn () => app(AcceptLoad::class)($load, $driver->refresh(), asDriver($driver))))->toBeNull();
});

it('does not read a comma before a decimal as thousands', function (string $typed, ?int $kg) {
    expect(Weight::kg($typed))->toBe($kg);
})->with([
    ['1,000', 1000000], ['١٬٠٠٠', 1000000], ['12,500.5', 12500500], ['1,250,000', 1250000000], ['34.5', 34500], ['٣٤٫٥', 34500], [' 1 000 ', 1000000],
    ['34,5', null], ['٣٤،٥', null], ['12,50', null], ['1,00,000', null], [',5', null], ['كثير', null], ['', null],
]);

it('still saves an order and a load whose product or place was deleted', function () {
    loadsOffice();
    $order = Order::factory()->create();
    $load = Load::factory()->open()->create(['order_id' => $order->id, 'product_id' => $order->product_id, 'destination_site_id' => $order->destination_site_id]);
    // The order is no longer among the last 200 either.
    Order::factory()->count(201)->create($order->only('merchant_id', 'product_id', 'destination_site_id'));
    collect([$order->product, $order->destination, $load->loadingSite])->each->delete();

    Livewire::test(EditLoad::class, ['record' => $load->id])->fillForm(['driver_fee' => 1400])->call('save')->assertHasNoFormErrors();
    Livewire::test(EditOrder::class, ['record' => $order->id])->fillForm(['status' => OrderStatus::Completed])->call('save')->assertHasNoFormErrors();
    expect($load->refresh()->driver_fee)->toBe('1400.00')->and($order->refresh()->status)->toBe(OrderStatus::Completed);

    // Another order cannot start with them.
    $form = Livewire::test(CreateLoad::class)->fillForm(['product_id' => $order->product_id, 'destination_site_id' => $order->destination_site_id])->call('create');
    $form->assertHasFormErrors(['product_id', 'destination_site_id']);
});

it('still saves a load for chosen drivers when one of them was suspended', function () {
    loadsOffice();
    $load = Load::factory()->open()->create(['audience' => 'chosen']);
    $load->chosenDrivers()->attach([driverFor($load)->id, ($gone = driverFor($load))->id]);
    $gone->update(['status' => 'suspended']);

    Livewire::test(EditLoad::class, ['record' => $load->id])->fillForm(['driver_fee' => 1400])->call('save')->assertHasNoFormErrors();
    expect($load->refresh()->driver_fee)->toBe('1400.00');
});

it('says so when a driver has already done a trip of the load, and gives no second one', function () {
    openPhoneLogin();
    $load = Load::factory()->open()->create();
    $driver = driverFor($load);
    $trip = app(AcceptLoad::class)($load, $driver, asDriver($driver, 'tap-1'))->shipment;
    $trip->update(['status' => ShipmentStatus::Delivered]);

    expect(refusal(fn () => app(AcceptLoad::class)($load, $driver, asDriver($driver))))->toBe(Refusal::HadPlace)
        ->and(refusal(fn () => app(JoinWaitingList::class)($load, $driver, asDriver($driver))))->toBe(Refusal::HadPlace)
        // The first tap, sent again, still gets its answer.
        ->and(app(AcceptLoad::class)($load, $driver, asDriver($driver, 'tap-1'))->shipment_id)->toBe($trip->id);
    $this->actingAs($driver->user)->getJson("/api/v1/loads/{$load->id}")->assertOk()->assertJsonPath('data.place', null)->assertJsonPath('data.refusal.reason', 'had_place');

    loadsOffice();
    Livewire::test(ViewLoad::class, ['record' => $load->id])->callAction('add_driver', ['driver_id' => $driver->id])->assertNotified(__('refusals.staff.had_place'));
    expect(Shipment::count())->toBe(1)->and($load->refresh()->trucks_taken)->toBe(1);
});
