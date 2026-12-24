<?php

use App\Drivers\ReviewDriver;
use App\Enums\DriverStatus;
use App\Enums\OrderStatus;
use App\Enums\PlaceStatus;
use App\Enums\Refusal;
use App\Enums\ShipmentEventType;
use App\Enums\ShipmentStatus;
use App\Enums\SiteType;
use App\Enums\Source;
use App\Events\ShipmentMoved;
use App\Loads\AcceptLoad;
use App\Models\ClientAction;
use App\Models\Driver;
use App\Models\Load;
use App\Models\Order;
use App\Models\Shipment;
use App\Models\Site;
use App\Models\User;
use App\Shipments\CancelShipment;
use App\Shipments\ConfirmDelivery;
use App\Shipments\Journal;
use App\Shipments\MoveShipment;
use App\Shipments\StartShipment;
use App\Shipments\TripRules;
use App\Support\Origin;
use App\Support\Position;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;

function trip(ShipmentStatus $status = ShipmentStatus::Assigned, bool $abroad = true): Shipment
{
    $trip = Shipment::factory()->driven($status)->create();
    $abroad || $trip->destination->update(['country_iso3' => 'IRQ']);

    return $trip->refresh()->load('driver.user');
}

function move(Shipment $trip, ShipmentStatus $to, ?Origin $by = null, ?Position $at = null): Shipment
{
    return app(MoveShipment::class)($trip, $to, $by ?? asDriver($trip->driver), $at);
}

function office(): Origin
{
    return Origin::staff(User::factory()->create());
}

beforeEach(fn () => Queue::fake());

it('takes a trip abroad from loading to the customer, one button at a time', function () {
    Event::fake([ShipmentMoved::class]);
    $trip = trip();
    $steps = [];

    foreach (range(1, 6) as $ignored) {
        if ($next = TripRules::next($trip)) {
            $trip = move($trip, $next, at: new Position(33.3, 44.4, 12))->load(['loadingSite', 'destination', 'driver.user']);
            $steps[] = $next->value;
        } elseif ($trip->status === ShipmentStatus::AtLoading) {
            giveCertificate($trip);
            $trip = $trip->fresh(['loadingSite', 'destination', 'driver.user']);
        }
    }

    expect($steps)->toBe(['at_loading', 'at_border', 'in_transit', 'arrived'])
        ->and($trip->status)->toBe(ShipmentStatus::Arrived)
        ->and(array_map(fn ($stage) => $stage->value, TripRules::stages($trip)))->toBe(['assigned', 'at_loading', 'loaded', 'at_border', 'in_transit', 'arrived', 'delivered']);

    $events = $trip->events()->get();
    expect($events->pluck('to_status')->map->value->all())->toBe(['at_loading', 'loaded', 'at_border', 'in_transit', 'arrived'])
        ->and($events[0]->only('latitude', 'accuracy_m', 'site_id', 'source', 'user_id'))->toBe(['latitude' => '33.300000', 'accuracy_m' => 12, 'site_id' => $trip->loading_site_id, 'source' => Source::App, 'user_id' => $trip->driver->user_id])
        ->and($events[0]->mapUrl())->toContain('33.300000,44.400000')
        ->and($events[1]->source)->toBe(Source::Excel)->and($events[1]->note)->toContain("TEST-{$trip->id}")->toContain('34');
    Event::assertDispatchedTimes(ShipmentMoved::class, 5);
});

it('has no border on a road inside Iraq', function () {
    $trip = trip(ShipmentStatus::Loaded, abroad: false);

    expect(TripRules::next($trip))->toBe(ShipmentStatus::Arrived)
        ->and(refusal(fn () => move($trip, ShipmentStatus::AtBorder)))->toBe(Refusal::WrongStep)
        ->and(TripRules::stages($trip))->not->toContain(ShipmentStatus::AtBorder)
        ->and(TripRules::forStaff($trip))->not->toContain(ShipmentStatus::AtBorder);
});

it('lets a driver skip a step they forgot, never go back, and never leave before loading', function () {
    $trip = trip(ShipmentStatus::Loaded);

    expect(move($trip, ShipmentStatus::Arrived)->status)->toBe(ShipmentStatus::Arrived)
        // A button on an old message changes nothing.
        ->and(move($trip, ShipmentStatus::AtBorder)->status)->toBe(ShipmentStatus::Arrived)
        ->and($trip->events()->count())->toBe(1);

    $waiting = trip();
    expect(refusal(fn () => move($waiting, ShipmentStatus::AtBorder)))->toBe(Refusal::NeedsCertificate)
        ->and(refusal(fn () => move($waiting, ShipmentStatus::Arrived, office())))->toBe(Refusal::NeedsCertificate)
        // These come from papers or from the office.
        ->and(refusal(fn () => move($waiting, ShipmentStatus::Loaded)))->toBe(Refusal::NeedsCertificate)
        ->and(refusal(fn () => move($waiting, ShipmentStatus::Loaded, office())))->toBe(Refusal::NeedsCertificate)
        ->and(refusal(fn () => move(trip(ShipmentStatus::AtBorder), ShipmentStatus::Delivered)))->toBe(Refusal::WrongStep)
        ->and(refusal(fn () => move($trip, ShipmentStatus::Cancelled, office())))->toBe(Refusal::WrongStep)
        ->and($waiting->refresh()->status)->toBe(ShipmentStatus::Assigned);
});

it('lets the office move a trip by hand to its end', function () {
    $trip = trip();

    expect(array_map(fn ($to) => $to->value, TripRules::forStaff($trip)))->toBe(['at_loading']);
    giveCertificate($trip);
    expect(array_map(fn ($to) => $to->value, TripRules::forStaff($trip->refresh()->load(['loadingSite', 'destination']))))
        ->toBe(['departed', 'at_border', 'customs_cleared', 'in_transit', 'arrived', 'delivered']);
    move($trip, ShipmentStatus::Departed, office());
    move($trip, ShipmentStatus::Delivered, office());
    expect($trip->refresh()->delivered_at)->not->toBeNull()->and($trip->departed_at)->not->toBeNull()
        ->and($trip->driver->liveTrip())->toBeNull()
        ->and(refusal(fn () => move($trip, ShipmentStatus::Closed, office())))->toBe(Refusal::NeedsDelivery);
    app(ConfirmDelivery::class)($trip, office(), 34000, true);
    expect(move($trip, ShipmentStatus::Closed, office())->closed_at)->not->toBeNull()
        ->and(TripRules::forStaff($trip->refresh()->load(['loadingSite', 'destination'])))->toBe([])
        ->and(refusal(fn () => app(CancelShipment::class)($trip, office(), 'خطأ')))->toBe(Refusal::TooLate);
});

it('keeps the time a phone gives for a step, within reason', function () {
    $this->travelTo('2027-03-10 12:00:00');
    $times = array_map(fn (string $time): string => move(trip(), ShipmentStatus::AtLoading, new Origin(User::factory()->create(), Source::App, at: CarbonImmutable::parse($time)))
        ->events()->first()->occurred_at->format('m-d H:i'), ['2027-03-10 08:00:00', '2027-03-10 18:00:00', '2027-01-01 08:00:00']);

    expect($times)->toBe(['03-10 08:00', '03-10 12:00', '03-10 12:00']);

    // A slow clock does not put a step before the one that came first.
    $trip = move(trip(), ShipmentStatus::AtLoading, new Origin(User::factory()->create(), Source::App, at: CarbonImmutable::parse('2027-03-10 11:00:00')));
    giveCertificate($trip, ['leftAt' => CarbonImmutable::parse('2027-03-10 10:00:00')]);
    expect($trip->events()->get()->map(fn ($event) => $event->to_status->value.' '.$event->occurred_at->format('H:i'))->all())->toBe(['at_loading 11:00', 'loaded 11:00', 'departed 11:00']);
});

it('does not move a step to the time of a note the office wrote meanwhile', function () {
    $this->travelTo('2027-03-10 08:00:00');
    $trip = move(trip(), ShipmentStatus::AtLoading);
    $this->travelTo('2027-03-10 12:00:00');
    giveCertificate($trip, ['leftAt' => CarbonImmutable::parse('2027-03-10 09:00:00')]);
    Journal::write($trip, ShipmentEventType::Note, office(), ['note' => 'اتصلنا به']);

    // Pressed without internet at ten, sent at two.
    $this->travelTo('2027-03-10 14:00:00');
    move($trip->refresh(), ShipmentStatus::AtBorder, new Origin($trip->driver->user, Source::App, at: CarbonImmutable::parse('2027-03-10 10:00:00')));
    expect($trip->events()->where('to_status', ShipmentStatus::AtBorder)->sole()->occurred_at->format('H:i'))->toBe('10:00');
});

it('asks for no certificate where there is none to give: a port or our own store', function () {
    $trip = trip();
    $trip->loadingSite->update(['type' => SiteType::Port]);
    $trip = move($trip, ShipmentStatus::AtLoading)->load(['loadingSite', 'destination', 'driver.user']);

    expect(TripRules::next($trip))->toBe(ShipmentStatus::Loaded)
        ->and(refusal(fn () => move($trip, ShipmentStatus::AtBorder)))->toBe(Refusal::WrongStep)
        ->and(refusal(fn () => giveCertificate($trip)))->toBe(Refusal::WrongStep);
    $trip = move($trip, ShipmentStatus::Loaded);
    move($trip, ShipmentStatus::Delivered, office());
    app(ConfirmDelivery::class)($trip, office(), null, null);
    expect(move($trip, ShipmentStatus::Closed, office())->status)->toBe(ShipmentStatus::Closed);
});

it('tells of a truck that was given to a driver as it was planned', function () {
    Event::fake([ShipmentMoved::class]);
    $driver = Driver::factory()->complete(DriverStatus::Approved)->create();
    $data = Shipment::factory()->make()->only(['product_id', 'loading_site_id', 'destination_site_id', 'planned_kg', 'planned_loading_on']);
    app(StartShipment::class)->plan($data, null, office());
    Event::assertNotDispatched(ShipmentMoved::class);

    $trip = app(StartShipment::class)->plan($data, $driver, office());
    Event::assertDispatchedTimes(ShipmentMoved::class, 1);
    Event::assertDispatched(ShipmentMoved::class, fn ($event) => $event->shipment->is($trip) && $event->event->to_status === ShipmentStatus::Assigned);
});

it('plans a truck without an announcement and gives it to a driver later', function () {
    $order = Order::factory()->create();
    $start = app(StartShipment::class);
    $data = [...$order->only(['product_id', 'destination_site_id']), 'order_id' => $order->id, 'loading_site_id' => Site::factory()->create()->id, 'planned_kg' => 34000, 'planned_loading_on' => now()->addDays(2)->toDateString()];

    $planned = $start->plan($data, null, office());
    expect($planned->status)->toBe(ShipmentStatus::Planned)->and($order->refresh()->status)->toBe(OrderStatus::InProgress)->and($order->arrangedKg())->toBe(34000);

    $driver = Driver::factory()->complete(DriverStatus::Approved)->create();
    $assigned = $start->assign($planned, $driver, office());
    expect($assigned->only('status', 'driver_id', 'plate'))->toBe(['status' => ShipmentStatus::Assigned, 'driver_id' => $driver->id, 'plate' => $driver->vehicle->plate()])
        ->and($assigned->events()->count())->toBe(2)
        ->and(refusal(fn () => $start->assign($assigned, $driver, office())))->toBe(Refusal::WrongStep)
        ->and(refusal(fn () => $start->plan($data, $driver, office())))->toBe(Refusal::Busy)
        ->and(refusal(fn () => $start->plan($data, Driver::factory()->complete()->create(), office())))->toBe(Refusal::NotApproved)
        ->and(Shipment::count())->toBe(1);

    app(CancelShipment::class)($assigned, office(), 'تأجّل الطلب');
    expect($driver->liveTrip())->toBeNull()->and($order->arrangedKg())->toBe(0)
        ->and($assigned->events()->get()->last()->note)->toBe('تأجّل الطلب');
});

it('gives the place back when the office cancels a trip that came from a load', function () {
    $load = Load::factory()->open(1)->create();
    $driver = driverFor($load);
    $place = app(AcceptLoad::class)($load, $driver, asDriver($driver));

    $trip = app(CancelShipment::class)($place->shipment, office(), 'عطل في السيارة');

    expect($trip->status)->toBe(ShipmentStatus::Cancelled)
        ->and($place->refresh()->only('status', 'reason', 'is_late'))->toBe(['status' => PlaceStatus::Removed, 'reason' => 'عطل في السيارة', 'is_late' => false])
        ->and($load->refresh()->trucks_taken)->toBe(0);
});

it('never changes or deletes what happened', function () {
    $event = move(trip(), ShipmentStatus::AtLoading)->events()->first();

    expect(fn () => $event->update(['note' => 'x']))->toThrow(LogicException::class)
        ->and(fn () => $event->delete())->toThrow(LogicException::class);
});

it('keeps the file of a driver who has trips', function () {
    $trip = trip();

    expect(refusal(fn () => app(ReviewDriver::class)->delete($trip->driver)))->toBe(Refusal::HasTrips)
        ->and($trip->driver->refresh()->exists)->toBeTrue();
});

it('forgets the keys of old requests', function () {
    move(trip(), ShipmentStatus::AtLoading, new Origin(User::factory()->create(), Source::App, 'old'));
    $this->travel(31)->days();
    move(trip(), ShipmentStatus::AtLoading, new Origin(User::factory()->create(), Source::App, 'new'));

    $this->artisan('model:prune')->assertSuccessful();
    expect(ClientAction::query()->pluck('key')->all())->toBe(['new']);
});
