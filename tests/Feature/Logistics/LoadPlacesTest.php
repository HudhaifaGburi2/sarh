<?php

use App\Enums\DriverStatus;
use App\Enums\LoadAudience;
use App\Enums\LoadStatus;
use App\Enums\OrganizationStatus;
use App\Enums\PlaceStatus;
use App\Enums\Refusal;
use App\Enums\ShipmentStatus;
use App\Events\LoadCancelled;
use App\Events\LoadFilled;
use App\Events\LoadOpened;
use App\Events\PlaceLeft;
use App\Events\PlaceOffered;
use App\Events\PlaceTaken;
use App\Loads\AcceptLoad;
use App\Loads\GroupMessage;
use App\Loads\JoinWaitingList;
use App\Loads\LeaveLoad;
use App\Loads\LoadBoard;
use App\Loads\LoadDrivers;
use App\Loads\RunLoad;
use App\Models\Driver;
use App\Models\Load;
use App\Models\LoadPlace;
use App\Models\Organization;
use App\Models\Shipment;
use App\Models\User;
use App\Support\Origin;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;

function accept(Load $load, Driver $driver, ?string $key = null): LoadPlace
{
    return app(AcceptLoad::class)($load, $driver, asDriver($driver, $key));
}

function waitFor(Load $load, Driver $driver): LoadPlace
{
    return app(JoinWaitingList::class)($load, $driver, asDriver($driver));
}

function leave(LoadPlace $place): LoadPlace
{
    return app(LeaveLoad::class)($place, asDriver($place->driver));
}

beforeEach(function () {
    Queue::fake();
    // Daytime in Baghdad, so offers run from now.
    $this->travelTo('2027-03-10 09:00:00');
});

it('gives a driver a place and a shipment, and counts down', function () {
    Event::fake([PlaceTaken::class, LoadFilled::class]);
    $load = Load::factory()->open(2)->create();
    $driver = driverFor($load);

    $place = accept($load, $driver);

    expect($place->status)->toBe(PlaceStatus::Taken)
        ->and($load->refresh()->only('trucks_taken', 'status'))->toBe(['trucks_taken' => 1, 'status' => LoadStatus::Open])
        ->and($load->freePlaces())->toBe(1);
    $shipment = $place->shipment;
    expect($shipment->tracking_no)->toMatch('/^SH-270310-[2-9A-HJKMNP-Z]{4}$/')
        ->and($shipment->status)->toBe(ShipmentStatus::Assigned)
        ->and($shipment->only('load_id', 'driver_id', 'vehicle_id', 'planned_kg', 'driver_fee'))->toBe([
            'load_id' => $load->id, 'driver_id' => $driver->id, 'vehicle_id' => $driver->vehicle_id, 'planned_kg' => 34000, 'driver_fee' => '1250.00',
        ])
        ->and($shipment->plate)->toBe($driver->vehicle->plate())
        ->and($shipment->events()->count())->toBe(1);
    Event::assertDispatched(PlaceTaken::class);
    Event::assertNotDispatched(LoadFilled::class);

    // A second tap changes nothing.
    expect(accept($load, $driver)->id)->toBe($place->id)->and($load->refresh()->trucks_taken)->toBe(1);

    accept($load, driverFor($load));
    expect($load->refresh()->status)->toBe(LoadStatus::Filled)->and($load->filled_at)->not->toBeNull();
    Event::assertDispatched(LoadFilled::class);

    expect(refusal(fn () => accept($load, driverFor($load))))->toBe(Refusal::Full)
        ->and($load->refresh()->trucks_taken)->toBe(2)->and(Shipment::count())->toBe(2);
});

it('says why a driver cannot take a load', function (Closure $spoil, Refusal $reason) {
    $load = Load::factory()->open()->create();
    $driver = driverFor($load);
    $spoil($driver, $load);

    expect(refusal(fn () => accept($load, $driver->refresh())))->toBe($reason)
        ->and(refusal(fn () => waitFor($load, $driver)))->toBe($reason)
        ->and(LoadPlace::count())->toBe(0)->and($load->refresh()->trucks_taken)->toBe(0);
})->with([
    'not approved' => [fn (Driver $d) => $d->update(['status' => DriverStatus::Submitted]), Refusal::NotApproved],
    'suspended' => [fn (Driver $d) => $d->update(['status' => DriverStatus::Suspended]), Refusal::NotApproved],
    'company not approved' => [fn (Driver $d) => $d->update(['organization_id' => Organization::factory()->carrier()->create(['status' => OrganizationStatus::Pending])->id]), Refusal::NotApproved],
    'not available' => [fn (Driver $d) => $d->update(['is_available' => false]), Refusal::NotAvailable],
    'other product' => [fn (Driver $d) => $d->products()->detach(), Refusal::WrongProduct],
    'other truck' => [fn (Driver $d) => $d->vehicle->update(['body' => 'flatbed']), Refusal::WrongTruck],
    'other country' => [fn (Driver $d) => $d->syncDestinations(['IRQ']), Refusal::WrongCountry],
    'no truck' => [fn (Driver $d) => $d->update(['vehicle_id' => null]), Refusal::NoTruck],
    'سنوية runs out before loading' => [fn (Driver $d) => $d->vehicle->update(['registration_expires_on' => now()->addDays(2)]), Refusal::ExpiredDocument],
    'licence ran out' => [fn (Driver $d) => $d->update(['licence_expires_on' => now()->subDay()]), Refusal::ExpiredDocument],
    'insurance ran out' => [fn (Driver $d) => $d->vehicle->update(['insurance_expires_on' => now()->subDay()]), Refusal::ExpiredDocument],
    'passport ran out' => [fn (Driver $d) => $d->update(['passport_expires_on' => now()->addDay()]), Refusal::ExpiredDocument],
    'on a trip' => [fn (Driver $d) => Shipment::factory()->driven(driver: $d)->create(), Refusal::Busy],
    'truck on a trip' => [fn (Driver $d) => Shipment::factory()->driven(driver: Driver::factory()->complete(DriverStatus::Approved)->create(['vehicle_id' => $d->vehicle_id]))->create(), Refusal::TruckBusy],
    'for chosen drivers' => [fn (Driver $d, Load $l) => $l->update(['audience' => LoadAudience::Chosen]), Refusal::NotForDriver],
    'closed' => [fn (Driver $d, Load $l) => $l->forceFill(['status' => LoadStatus::Closed])->save(), Refusal::Closed],
    'still a draft' => [fn (Driver $d, Load $l) => $l->forceFill(['status' => LoadStatus::Draft])->save(), Refusal::Closed],
    'closing time passed' => [fn (Driver $d, Load $l) => $l->update(['closes_at' => now()->subMinute()]), Refusal::Closed],
    'loading days passed' => [fn (Driver $d, Load $l) => $l->update(['loading_from' => now()->subDays(3), 'loading_to' => now()->subDay()]), Refusal::Closed],
]);

it('does not ask for a passport on a road inside Iraq, and takes papers that are missing', function () {
    $load = Load::factory()->open()->create();
    $load->destination->update(['country_iso3' => 'IRQ']);

    expect(accept($load, driverFor($load, ['passport_expires_on' => now()->subYear(), 'licence_expires_on' => null]))->status)->toBe(PlaceStatus::Taken);
});

it('lets staff add a driver they spoke with, by the same safety rules', function () {
    $load = Load::factory()->open(1)->create(['audience' => LoadAudience::Chosen]);
    $driver = driverFor($load, ['is_available' => false]);
    $driver->products()->detach();
    $staff = Origin::staff(User::factory()->create());

    expect(app(AcceptLoad::class)($load, $driver, $staff)->status)->toBe(PlaceStatus::Taken)
        ->and(refusal(fn () => app(AcceptLoad::class)($load, driverFor($load), $staff)))->toBe(Refusal::Full);

    $other = Load::factory()->open()->create();
    expect(refusal(fn () => app(AcceptLoad::class)($other, $driver->refresh(), $staff)))->toBe(Refusal::Busy)
        ->and(refusal(fn () => app(AcceptLoad::class)($other, driverFor($other, ['status' => DriverStatus::Rejected]), $staff)))->toBe(Refusal::NotApproved);
});

it('does the same request once', function () {
    $load = Load::factory()->open()->create();
    $driver = driverFor($load);

    $first = accept($load, $driver, 'tap-1');
    leave($first);

    // The first tap arrives again, late: it gets its old answer and takes no new place.
    expect(accept($load, $driver, 'tap-1')->id)->toBe($first->id)
        ->and($load->refresh()->trucks_taken)->toBe(0)
        ->and(LoadPlace::count())->toBe(1);

    // The same key for someone or something else is refused.
    expect(refusal(fn () => accept($load, driverFor($load), 'tap-1')))->toBe(Refusal::KeyUsed)
        ->and(refusal(fn () => app(JoinWaitingList::class)($load, $driver, asDriver($driver, 'tap-1'))))->toBe(Refusal::KeyUsed);

    // A refused request can be sent again with its key.
    $driver->update(['is_available' => false]);
    expect(refusal(fn () => accept($load, $driver->refresh(), 'tap-2')))->toBe(Refusal::NotAvailable);
    $driver->update(['is_available' => true]);
    expect(accept($load, $driver->refresh(), 'tap-2')->status)->toBe(PlaceStatus::Taken);
});

it('offers a free place to the first driver waiting, then to the next', function () {
    Event::fake([PlaceOffered::class, PlaceLeft::class]);
    $load = Load::factory()->open(1)->create();
    $holder = accept($load, driverFor($load));
    [$first, $second, $third] = [waitFor($load, driverFor($load)), waitFor($load, driverFor($load)), waitFor($load, driverFor($load))];

    expect($first->status)->toBe(PlaceStatus::Waiting)->and(LoadBoard::position($third))->toBe(3);

    // The first one waiting has taken other work: they keep their turn and are not asked.
    Shipment::factory()->driven(driver: $first->driver)->create();
    leave($holder);

    expect($load->refresh()->only('status', 'trucks_taken'))->toBe(['status' => LoadStatus::Open, 'trucks_taken' => 0])
        ->and($first->refresh()->status)->toBe(PlaceStatus::Waiting)
        ->and($second->refresh()->status)->toBe(PlaceStatus::Offered)
        ->and($second->offer_expires_at->equalTo(now()->addMinutes(30)))->toBeTrue();
    Event::assertDispatchedTimes(PlaceOffered::class, 1);

    // It is kept for them: nobody else can take it, waiting or not.
    expect($load->freePlaces())->toBe(0)
        ->and(refusal(fn () => accept($load, driverFor($load))))->toBe(Refusal::Full)
        ->and(refusal(fn () => accept($load, $third->driver)))->toBe(Refusal::Full);

    // No answer: the next one is asked, and takes it.
    $this->travel(31)->minutes();
    app(RunLoad::class)->tick();
    expect($second->refresh()->status)->toBe(PlaceStatus::Expired)->and($third->refresh()->status)->toBe(PlaceStatus::Offered);
    expect(accept($load, $third->driver)->id)->toBe($third->id)
        ->and($load->refresh()->only('status', 'trucks_taken'))->toBe(['status' => LoadStatus::Filled, 'trucks_taken' => 1]);
});

it('asks a waiting driver as soon as they are free again, and one broken load does not hold up the others', function () {
    [$broken, $load] = Load::factory()->open(1)->count(2)->create();
    $holders = [accept($broken, driverFor($broken)), accept($load, driverFor($load))];
    [$other, $busy] = [waitFor($broken, driverFor($broken)), waitFor($load, driverFor($load))];
    collect([$other, $busy])->each(fn (LoadPlace $place) => $place->driver->update(['is_available' => false]));
    array_map(leave(...), $holders);
    expect($busy->refresh()->status)->toBe(PlaceStatus::Waiting);

    collect([$other, $busy])->each(fn (LoadPlace $place) => $place->driver->update(['is_available' => true]));
    LoadPlace::updating(fn (LoadPlace $place) => $place->load_id === $broken->id ? throw new RuntimeException('broken') : null);
    app(RunLoad::class)->tick();

    expect($busy->refresh()->status)->toBe(PlaceStatus::Offered)->and($other->refresh()->status)->toBe(PlaceStatus::Waiting);
});

it('passes on an offer that is declined, and offers a free place at once to a driver who waits', function () {
    $load = Load::factory()->open(1)->create();
    $holder = accept($load, driverFor($load));
    [$first, $second] = [waitFor($load, driverFor($load)), waitFor($load, driverFor($load))];

    leave($holder);
    leave($first->refresh());
    expect($first->refresh()->only('status', 'is_late'))->toBe(['status' => PlaceStatus::Left, 'is_late' => false])
        ->and($second->refresh()->status)->toBe(PlaceStatus::Offered);

    leave($second);
    expect($load->refresh()->freePlaces())->toBe(1)
        ->and(waitFor($load, driverFor($load))->status)->toBe(PlaceStatus::Offered);
});

it('runs an offer made at night from the morning', function (string $now, string $until) {
    $load = Load::factory()->open(1)->create();
    $holder = accept($load, driverFor($load));
    $next = waitFor($load, driverFor($load));

    $this->travelTo($now);
    leave($holder);

    expect($next->refresh()->offer_expires_at->format('Y-m-d H:i'))->toBe($until);
})->with([
    'day' => ['2027-03-10 10:00', '2027-03-10 10:30'],
    // Baghdad is three hours ahead of the times here, which are UTC.
    'late evening' => ['2027-03-10 19:30', '2027-03-11 04:30'],
    'after midnight' => ['2027-03-10 23:00', '2027-03-11 04:30'],
]);

it('counts a late cancellation only for a trip given up close to loading', function () {
    $load = Load::factory()->open(5)->create(['loading_from' => '2027-03-12', 'loading_to' => '2027-03-13']);
    [$early, $late, $noShow, $removed] = array_map(fn () => accept($load, driverFor($load)), range(1, 4));
    $staff = Origin::staff(User::factory()->create());

    expect(leave($early)->is_late)->toBeFalse();

    // 24 hours before the first loading day begins in Baghdad.
    $this->travelTo('2027-03-10 21:01:00');
    expect(leave($late)->is_late)->toBeTrue()
        ->and(app(LeaveLoad::class)->noShow($noShow, $staff)->only('status', 'is_late'))->toBe(['status' => PlaceStatus::NoShow, 'is_late' => true])
        ->and(app(LeaveLoad::class)($removed, $staff, 'تغيّر الموعد')->only('status', 'is_late', 'reason'))->toBe(['status' => PlaceStatus::Removed, 'is_late' => false, 'reason' => 'تغيّر الموعد'])
        ->and($load->refresh()->trucks_taken)->toBe(0)
        ->and(Shipment::query()->where('status', ShipmentStatus::Cancelled)->count())->toBe(4);
});

it('keeps a driver from giving up a loaded truck, and lets staff do it', function () {
    $load = Load::factory()->open(1)->create();
    $place = accept($load, driverFor($load));
    $staff = Origin::staff(User::factory()->create());
    giveCertificate($place->shipment);

    expect(refusal(fn () => leave($place)))->toBe(Refusal::TooLate)->and($place->refresh()->status)->toBe(PlaceStatus::Taken);
    expect(app(LeaveLoad::class)($place, $staff)->status)->toBe(PlaceStatus::Removed)
        ->and($place->shipment->refresh()->status)->toBe(ShipmentStatus::Cancelled);
});

it('announces now or later, and closes on time', function () {
    Event::fake([LoadOpened::class]);
    $run = app(RunLoad::class);
    $now = Load::factory()->create();
    $later = Load::factory()->create(['publish_at' => now()->addHour()]);

    expect($run->publish($now)->status)->toBe(LoadStatus::Open)
        ->and($run->publish($later)->status)->toBe(LoadStatus::Scheduled)
        ->and(refusal(fn () => $run->publish($now)))->toBe(Refusal::Closed);
    Event::assertDispatchedTimes(LoadOpened::class, 1);

    $now->update(['closes_at' => now()->addHours(2)]);
    accept($now, driverFor($now));
    $now->update(['trucks_needed' => 1]);
    $waiting = LoadPlace::query()->create(['load_id' => $now->id, 'driver_id' => ($d = driverFor($now))->id, 'vehicle_id' => $d->vehicle_id, 'status' => PlaceStatus::Waiting, 'source' => 'app']);

    $this->travel(61)->minutes();
    $run->tick();
    expect($later->refresh()->status)->toBe(LoadStatus::Open)->and($later->opened_at)->not->toBeNull();

    $this->travel(60)->minutes();
    $run->tick();
    expect($now->refresh()->status)->toBe(LoadStatus::Closed)
        ->and($waiting->refresh()->status)->toBe(PlaceStatus::Expired)
        ->and($now->places()->where('status', PlaceStatus::Taken)->count())->toBe(1);

    // Opened again for the drivers who still want it.
    $run->setTrucks($now, 3);
    expect($run->reopen($now)->only('status', 'closes_at'))->toBe(['status' => LoadStatus::Open, 'closes_at' => null]);
});

it('raises the number of trucks and asks the drivers waiting', function () {
    $run = app(RunLoad::class);
    $load = Load::factory()->open(2)->create();
    accept($load, driverFor($load));
    accept($load, driverFor($load));
    $waiting = waitFor($load, driverFor($load));

    expect(refusal(fn () => $run->setTrucks($load, 1)))->toBe(Refusal::BelowTaken);
    $run->setTrucks($load, 3);
    expect($load->refresh()->only('status', 'trucks_needed'))->toBe(['status' => LoadStatus::Open, 'trucks_needed' => 3])
        ->and($waiting->refresh()->status)->toBe(PlaceStatus::Offered)
        // The offered place counts too.
        ->and(refusal(fn () => $run->setTrucks($load, 2)))->toBe(Refusal::BelowTaken);
});

it('cancels a load: trucks not loaded are free again, loaded ones go on', function () {
    Event::fake([LoadCancelled::class]);
    $staff = Origin::staff(User::factory()->create());
    $load = Load::factory()->open(2)->create();
    [$loaded, $empty] = [accept($load, driverFor($load)), accept($load, driverFor($load))];
    $waiting = waitFor($load, driverFor($load));
    giveCertificate($loaded->shipment);

    app(RunLoad::class)->cancel($load, $staff, 'ألغى الزبون الطلب');

    expect($load->refresh()->only('status', 'trucks_taken'))->toBe(['status' => LoadStatus::Cancelled, 'trucks_taken' => 1])
        ->and($loaded->refresh()->status)->toBe(PlaceStatus::Taken)
        ->and($empty->refresh()->only('status', 'reason', 'is_late'))->toBe(['status' => PlaceStatus::Removed, 'reason' => 'ألغى الزبون الطلب', 'is_late' => false])
        ->and($waiting->refresh()->status)->toBe(PlaceStatus::Removed)
        ->and($empty->driver->liveTrip())->toBeNull();
    Event::assertDispatched(LoadCancelled::class);

    // A draft nobody saw is dropped in silence.
    Event::fake([LoadCancelled::class]);
    app(RunLoad::class)->cancel(Load::factory()->create(), $staff, 'خطأ');
    Event::assertNotDispatched(LoadCancelled::class);
});

it('copies a load into a new round', function () {
    $load = Load::factory()->open(1)->create(['audience' => LoadAudience::Chosen, 'closes_at' => now()->addDay()]);
    $driver = driverFor($load);
    $load->chosenDrivers()->attach($driver);
    accept($load, $driver);

    $next = app(RunLoad::class)->nextRound($load->refresh(), ['trucks_needed' => 4, 'loading_from' => '2027-04-01', 'loading_to' => '2027-04-02'], Origin::staff($user = User::factory()->create()));

    expect($next->refresh()->only('status', 'trucks_needed', 'trucks_taken', 'product_id', 'opened_at', 'closes_at', 'filled_at', 'created_by'))->toBe([
        'status' => LoadStatus::Draft, 'trucks_needed' => 4, 'trucks_taken' => 0, 'product_id' => $load->product_id, 'opened_at' => null, 'closes_at' => null, 'filled_at' => null, 'created_by' => $user->id,
    ])->and($next->chosenDrivers()->pluck('drivers.id')->all())->toBe([$driver->id]);
});

it('shows a driver the loads that suit them', function () {
    $load = Load::factory()->open(1)->create();
    $driver = driverFor($load);
    $same = ['product_id' => $load->product_id, 'destination_site_id' => $load->destination_site_id];
    $chosen = Load::factory()->open()->create([...$same, 'audience' => LoadAudience::Chosen]);
    $draft = Load::factory()->create($same);
    $otherProduct = Load::factory()->open()->create();
    $numbers = fn (Driver $d) => LoadBoard::for($d->refresh())->pluck('id')->all();

    expect($numbers($driver))->toBe([$load->id])
        ->and(LoadBoard::find($driver, $otherProduct->id)?->id)->toBe($otherProduct->id)
        ->and(LoadBoard::find($driver, $chosen->id))->toBeNull()
        ->and(LoadBoard::find($driver, $draft->id))->toBeNull();

    $chosen->chosenDrivers()->attach($driver);
    expect($numbers($driver))->toEqualCanonicalizing([$load->id, $chosen->id]);

    // Full: still shown for 48 hours, after the open ones. A driver who waits keeps seeing it.
    accept($load, driverFor($load));
    expect($numbers($driver))->toBe([$chosen->id, $load->id]);
    $waiting = driverFor($load);
    waitFor($load, $waiting);
    $this->travel(47)->hours();
    expect($numbers($driver))->toBe([$chosen->id, $load->id]);
    $this->travel(2)->hours();
    expect($numbers($driver))->toBe([$chosen->id])->and($numbers($waiting))->toBe([$load->id]);

    // The one they drive is not on the board.
    accept($chosen, $driver);
    expect($numbers($driver))->toBe([]);
});

it('writes the text for the drivers\' group, without the pay or the customer', function () {
    config(['sarh.features.driver_app' => true]);
    $load = Load::factory()->open(5)->create(['loading_from' => '2027-03-24', 'loading_to' => '2027-03-26']);
    accept($load, driverFor($load));
    $text = GroupMessage::for($load->refresh());

    expect($text)->toContain("نقلة رقم {$load->id}")->toContain('عمّان، الأردن')->toContain('1,000 طن')->toContain('24 إلى 26')->toContain('4')
        ->toContain("#load-{$load->id}")->not->toContain('1250')->not->toContain($load->destination->name)
        ->and(GroupMessage::for($load, 'en'))->toContain("Load {$load->id}")->toContain('24 to 26 March');
});

it('refuses in the database what the rules should never let through', function () {
    $load = Load::factory()->open(1)->create();
    $driver = driverFor($load);
    accept($load, $driver);

    expect(fn () => DB::table('loads')->where('id', $load->id)->update(['trucks_taken' => 2]))->toThrow('loads_places')
        ->and(fn () => Shipment::factory()->driven(driver: $driver)->create())->toThrow('active_driver_id')
        ->and(fn () => DB::table('load_places')->insert(['load_id' => $load->id, 'driver_id' => $driver->id, 'vehicle_id' => $driver->vehicle_id, 'status' => 'waiting', 'source' => 'app']))->toThrow('live_driver_id');
});

it('shows and gives a load for a flatbed only to flatbeds, also when our staff add the driver', function () {
    openPhoneLogin();
    $load = Load::factory()->open(2)->create(['truck_body' => 'flatbed']);
    [$tank, $flatbed] = [driverFor($load), driverFor($load)];
    $flatbed->vehicle->update(['body' => 'flatbed']);
    $flatbed->refresh();

    expect(LoadBoard::for($tank->refresh()))->toBeEmpty()->and(LoadBoard::for($flatbed)->modelKeys())->toBe([$load->id])
        ->and(LoadDrivers::of($load)->map->id->values()->all())->toBe([$flatbed->id])
        ->and(GroupMessage::for($load))->toContain('السيارة المطلوبة: سطحة')
        ->and(GroupMessage::for(Load::factory()->open()->create()))->not->toContain('المطلوبة')
        ->and(refusal(fn () => app(AcceptLoad::class)($load, $tank, Origin::staff(User::factory()->create()))))->toBe(Refusal::WrongTruck)
        ->and(accept($load, $flatbed)->status)->toBe(PlaceStatus::Taken);
});
