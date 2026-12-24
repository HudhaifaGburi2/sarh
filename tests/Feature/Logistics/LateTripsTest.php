<?php

use App\Enums\ShipmentEventType;
use App\Enums\ShipmentStatus;
use App\Enums\Source;
use App\Enums\TripDelay;
use App\Filament\Pages\ManageLogisticsSettings;
use App\Filament\Pages\TruckMap;
use App\Filament\Resources\Shipments\Pages\ListShipments;
use App\Models\Load;
use App\Models\Shipment;
use App\Models\User;
use App\Settings\LogisticsSettings;
use App\Shipments\Journal;
use App\Shipments\LateTrips;
use App\Shipments\MoveShipment;
use App\Shipments\Pay\ChangeFee;
use App\Shipments\RecordPosition;
use App\Support\Origin;
use App\Support\Position;
use Filament\Facades\Filament;
use Livewire\Livewire;

/** On the road since now, with its last step as the only sign of life. */
function movingTrip(ShipmentStatus $status = ShipmentStatus::InTransit): Shipment
{
    $trip = Shipment::factory()->driven($status)->create(['driver_fee' => 900]);
    Journal::moved($trip, ShipmentStatus::Assigned, asDriver($trip->driver));

    return $trip->load(['driver.user', 'destination']);
}

/** @return list<int> */
function lateOnes(): array
{
    return app(LateTrips::class)->query()->orderBy('id')->pluck('id')->all();
}

beforeEach(function (): void {
    $this->travelTo('2027-03-10 09:00:00');
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->admin = staff('admin');
    $this->admin->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
});

it('finds a truck that did not come to its loading', function () {
    $load = Load::factory()->open()->create(['loading_from' => '2027-03-11', 'loading_to' => '2027-03-13']);
    $announced = Shipment::factory()->driven()->create(['load_id' => $load->id, 'planned_loading_on' => '2027-03-11']);
    $alone = Shipment::factory()->driven()->create(['planned_loading_on' => '2027-03-11']);
    $planned = Shipment::factory()->create(['planned_loading_on' => '2027-03-01']);

    $this->travelTo('2027-03-11 20:59:00'); // 23:59 in Baghdad
    expect(lateOnes())->toBe([]);
    $this->travelTo('2027-03-11 21:01:00');
    expect(lateOnes())->toBe([$alone->id])->and(LateTrips::reason($alone))->toBe(TripDelay::NotLoading);
    $this->travelTo('2027-03-13 21:01:00');
    expect(lateOnes())->toBe([$announced->id, $alone->id])->not->toContain($planned->id);
});

it('finds a truck that says nothing for a day', function () {
    $trip = movingTrip();
    $this->travel(24 * 60 - 1)->minutes();
    expect(lateOnes())->toBe([]);
    $this->travel(1)->minutes();
    expect(lateOnes())->toBe([$trip->id])->and(LateTrips::reason($trip))->toBe(TripDelay::Silent);

    // Money is no sign of life, a place or a note is.
    app(ChangeFee::class)($trip, '1000', 'USD', Origin::staff($this->admin), 'انتظار');
    expect(lateOnes())->toBe([$trip->id]);
    app(RecordPosition::class)($trip, new Position(32.5, 40.1, 20), asDriver($trip->driver));
    expect(lateOnes())->toBe([]);
    $this->travel(25)->hours();
    expect(lateOnes())->toBe([$trip->id]);
    Journal::write($trip, ShipmentEventType::Note, Origin::staff($this->admin), ['note' => 'اتصلنا به، ينتظر عند المنفذ']);
    expect(lateOnes())->toBe([]);

    $this->travel(25)->hours();
    app(MoveShipment::class)($trip->refresh(), ShipmentStatus::Arrived, asDriver($trip->driver));
    expect(lateOnes())->toBe([]);

    // How long is a setting.
    app(LogisticsSettings::class)->fill(['silent_hours' => 2])->save();
    $this->travel(3)->hours();
    expect(lateOnes())->toBe([$trip->id]);
    $trip->update(['status' => ShipmentStatus::Delivered]);
    expect(lateOnes())->toBe([]);
});

it('does not call a truck silent whose old step has just reached us', function () {
    $trip = movingTrip(ShipmentStatus::AtBorder);
    $this->travel(30)->hours();
    expect(lateOnes())->toBe([$trip->id]);

    app(MoveShipment::class)($trip, ShipmentStatus::InTransit, new Origin($trip->driver->user, Source::App, at: now()->subHours(28)));
    expect(lateOnes())->toBe([]);
});

it('rings the bell once for each delay', function () {
    $trip = movingTrip();
    $bell = fn (): int => $this->admin->notifications()->count();
    $this->artisan('trips:tick');
    expect($bell())->toBe(0);

    $this->travel(25)->hours();
    $this->artisan('trips:tick');
    $this->artisan('trips:tick');
    expect($bell())->toBe(1);
    $told = $this->admin->notifications()->first()->data;
    expect($told['title'])->toContain($trip->tracking_no)->and($told['body'])->toContain($trip->driver->full_name)->toContain(TripDelay::Silent->label('ar'));

    app(RecordPosition::class)($trip, new Position(32.5, 40.1, 20), asDriver($trip->driver));
    $this->artisan('trips:tick');
    expect($trip->refresh()->late_told_at)->toBeNull();
    $this->travel(25)->hours();
    $this->artisan('trips:tick');
    expect($bell())->toBe(2);
});

it('lists the late trips, and lets staff set how long is late', function () {
    $this->actingAs($this->admin);
    [$late, $fine] = [movingTrip(), null];
    $this->travel(25)->hours();
    $fine = movingTrip();
    Livewire::test(ListShipments::class)->set('activeTab', 'late')->assertCanSeeTableRecords([$late])->assertCanNotSeeTableRecords([$fine]);
    Livewire::test(ManageLogisticsSettings::class)->fillForm(['silent_hours' => 1])->call('save')->assertHasFormErrors(['silent_hours'])
        ->fillForm(['silent_hours' => 48])->call('save')->assertHasNoFormErrors();
    expect(app(LogisticsSettings::class)->refresh()->silent_hours)->toBe(48)->and(lateOnes())->toBe([]);
});

// The map ----------------------------------------------------------------------------------

it('shows where every truck on the road was last seen, the late ones first', function () {
    $this->actingAs($this->admin);
    $silent = movingTrip();
    app(RecordPosition::class)($silent, new Position(33.4, 43.2, 30), asDriver($silent->driver));
    $this->travel(25)->hours();
    $seen = movingTrip(ShipmentStatus::AtBorder);
    app(RecordPosition::class)($seen, new Position(32.5, 40.1, 30), asDriver($seen->driver));
    $this->travel(5)->minutes();
    app(RecordPosition::class)($seen, new Position(32.6, 39.9, 30), asDriver($seen->driver));
    $new = Shipment::factory()->driven()->create();
    $over = movingTrip(ShipmentStatus::Delivered);

    $trucks = app(TruckMap::class)->trucks();
    expect($trucks->pluck('id')->all())->toBe([$silent->tracking_no, $new->tracking_no, $seen->tracking_no])->not->toContain($over->tracking_no)
        ->and($trucks[0]['late'])->toBe(TripDelay::Silent->label())
        ->and($trucks[1]['at'])->toBeNull()
        ->and($trucks[2])->at->toBe([32.6, 39.9])->late->toBeNull()->driver->toBe($seen->driver->full_name);

    Livewire::test(TruckMap::class)->assertSee($silent->tracking_no)->assertSee($seen->driver->full_name)->call('look')->assertDispatched('trucks');
});

it('opens the map to staff who see transport, and its tiles\' address only there', function () {
    config(['sarh.map_tiles' => 'https://tiles.example.org/{z}/{x}/{y}.png', 'sarh.csp' => 'enforce', 'sarh.features.driver_app' => true]);
    $this->actingAs($this->admin);
    $policy = fn (string $page): string => (string) $this->get($page)->assertOk()->headers->get('Content-Security-Policy');
    expect($policy('/admin/truck-map'))->toContain('https://tiles.example.org')
        ->and($policy('/admin/shipments'))->not->toContain('tiles.example.org')
        ->and($policy('/driver'))->not->toContain('tiles.example.org');

    config(['sarh.map_tiles' => null]);
    expect($policy('/admin/truck-map'))->not->toContain('tiles.example.org');

    $editor = User::factory()->create(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP']);
    $editor->assignRole('editor');
    $this->actingAs($editor)->get('/admin/truck-map')->assertForbidden();
});
