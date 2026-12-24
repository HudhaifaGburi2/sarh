<?php

use App\Enums\DriverStatus;
use App\Enums\LoadAudience;
use App\Enums\PlaceStatus;
use App\Loads\AcceptLoad;
use App\Loads\JoinWaitingList;
use App\Loads\LeaveLoad;
use App\Loads\RunLoad;
use App\Models\Driver;
use App\Models\Load;
use App\Models\Organization;
use App\Models\Shipment;
use App\Models\User;
use App\Support\Origin;

beforeEach(function () {
    openPhoneLogin();
    $this->travelTo('2027-03-10 09:00:00');
});

it('lists the loads that suit the driver, with the pay and without the customer', function () {
    $load = Load::factory()->open(3)->create(['loading_from' => '2027-03-14', 'loading_to' => '2027-03-16', 'note' => 'صهريج مُدفّأ']);
    $load->loadingSite->update(['name' => 'مصنع سري']);
    $load->destination->update(['name' => 'زبون سري']);
    Load::factory()->open()->create();
    $driver = driverFor($load);

    $answer = $this->actingAs($driver->user)->getJson('/api/v1/loads', ['Accept-Language' => 'ar'])->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0', [
            'number' => $load->id, 'state' => 'open', 'product' => $load->product->localized('name', 'ar')->text, 'from' => 'بيجي، العراق', 'to' => 'عمّان، الأردن',
            'dates' => '14 إلى 16 آذار', 'trucks_needed' => 3, 'trucks_free' => 3, 'weight' => '34 طن', 'total' => '1,000 طن',
            'pay' => ['amount' => 1250, 'currency' => 'USD', 'text' => '1,250 دولار'], 'note' => 'صهريج مُدفّأ', 'place' => null,
        ]);
    expect($answer->content())->not->toContain('سري');

    $this->getJson("/api/v1/loads/{$load->id}")->assertOk()->assertJsonPath('data.refusal', null);
    $driver->update(['is_available' => false]);
    $this->getJson("/api/v1/loads/{$load->id}")->assertJsonPath('data.refusal.reason', 'not_available');
    $this->getJson('/api/v1/loads/999')->assertNotFound();
});

it('is only for approved drivers', function (Closure $as) {
    $load = Load::factory()->open()->create();
    $driver = driverFor($load);
    $status = $as($this, $driver);

    foreach ([['GET', '/loads'], ['GET', "/loads/{$load->id}"], ['POST', "/loads/{$load->id}/place"], ['POST', "/loads/{$load->id}/wait"], ['DELETE', "/loads/{$load->id}/place"], ['GET', '/me/trip'], ['POST', '/me/trips/SH-1/steps']] as [$method, $path]) {
        $this->json($method, "/api/v1{$path}")->assertStatus($status);
    }
    expect($load->refresh()->trucks_taken)->toBe(0);
})->with([
    'a guest' => [fn () => 401],
    'staff' => [function ($test) {
        $test->actingAs(staff());

        return 401;
    }],
    'not approved yet' => [function ($test, Driver $driver) {
        $driver->update(['status' => DriverStatus::Submitted]);
        $test->actingAs($driver->user);

        return 409;
    }],
    'suspended' => [function ($test, Driver $driver) {
        $driver->user->forceFill(['suspended_at' => now()])->save();
        $test->actingAs($driver->user);

        // Signed out at the first request, so a stranger at the next: both are refusals.
        $test->getJson('/api/v1/loads')->assertForbidden();
        auth()->forgetGuards();

        return 401;
    }],
]);

it('takes a load, once, and shows the trip with whom to call', function () {
    $load = Load::factory()->open(1)->create();
    $load->loadingSite->update(['name' => 'مصنع بيجي', 'contact_name' => 'أبو تجربة', 'contact_phone_e164' => '+9647700000001', 'latitude' => 34.9, 'longitude' => 43.4]);
    $driver = driverFor($load);
    $this->actingAs($driver->user)->getJson('/api/v1/me/trip')->assertOk()->assertExactJson(['data' => null]);

    $taken = $this->postJson("/api/v1/loads/{$load->id}/place", [], ['Idempotency-Key' => 'k1'])->assertOk()
        ->assertJsonPath('data.load', $load->id)
        ->assertJsonPath('data.from.name', 'مصنع بيجي')->assertJsonPath('data.from.contact', 'أبو تجربة')->assertJsonPath('data.from.phone', '+964 770 000 0001')
        ->assertJsonPath('data.status.value', 'assigned')->assertJsonPath('data.next.value', 'at_loading')
        ->assertJsonPath('data.can_leave', true)->assertJsonPath('data.leaving_is_late', false)
        ->assertJsonPath('data.stages.0.state', 'now')->assertJsonPath('data.stages.1.state', 'todo')->json('data');
    $this->postJson("/api/v1/loads/{$load->id}/place", [], ['Idempotency-Key' => 'k1'])->assertOk()->assertJsonPath('data.tracking_no', $taken['tracking_no']);
    $this->getJson('/api/v1/me/trip')->assertJsonPath('data.tracking_no', $taken['tracking_no']);
    $this->getJson("/api/v1/loads/{$load->id}")->assertJsonPath('data.place.status', 'taken')->assertJsonPath('data.state', 'full');
    expect(Shipment::count())->toBe(1);

    // Another driver: full, then waiting, then offered when the first gives it up.
    $this->actingAs(($second = driverFor($load))->user);
    $this->postJson("/api/v1/loads/{$load->id}/place", [], ['Accept-Language' => 'ar'])->assertConflict()->assertExactJson(['message' => __('refusals.full', [], 'ar'), 'reason' => 'full']);
    $this->postJson("/api/v1/loads/{$load->id}/wait")->assertOk()->assertJsonPath('data.place', ['status' => 'waiting', 'position' => 1, 'answer_by' => null]);

    $this->actingAs($driver->user)->deleteJson("/api/v1/loads/{$load->id}/place")->assertOk()->assertJsonPath('data.place', null)->assertJsonPath('data.state', 'full');
    $this->actingAs($second->user)->getJson('/api/v1/loads')->assertJsonPath('data.0.place', ['status' => 'offered', 'position' => null, 'answer_by' => now()->addMinutes(30)->toIso8601String()]);
    $this->travel(31)->minutes();
    $this->getJson('/api/v1/loads')->assertJsonPath('data.0.place.status', 'expired');

    // Nobody passed it on yet, or the schedule already did: either way they are told, and may wait again.
    $this->artisan('loads:tick');
    $this->getJson("/api/v1/loads/{$load->id}")->assertJsonPath('data.place', ['status' => 'expired', 'position' => null, 'answer_by' => null])->assertJsonPath('data.refusal', null);
    $this->postJson("/api/v1/loads/{$load->id}/wait")->assertOk()->assertJsonPath('data.place.status', 'offered');
    $this->travel(31)->minutes();
    $this->postJson("/api/v1/loads/{$load->id}/wait")->assertOk()->assertJsonPath('data.place.status', 'offered');
    $this->postJson("/api/v1/loads/{$load->id}/place")->assertOk();
    expect($second->liveTrip())->not->toBeNull();
});

it('lets a driver our staff put on a load for chosen drivers give the place up', function () {
    $load = Load::factory()->open()->create(['audience' => LoadAudience::Chosen]);
    [$driver, $other] = [driverFor($load), driverFor($load)];
    app(AcceptLoad::class)($load, $driver, Origin::staff(User::factory()->create()));

    $this->actingAs($other->user)->deleteJson("/api/v1/loads/{$load->id}/place")->assertNotFound();
    $this->actingAs($driver->user)->getJson('/api/v1/me/trip')->assertJsonPath('data.can_leave', true);
    $this->deleteJson("/api/v1/loads/{$load->id}/place")->assertOk();
    expect($load->refresh()->trucks_taken)->toBe(0);
    $this->getJson("/api/v1/loads/{$load->id}")->assertNotFound();
});

it('reports the steps of the trip, with the place and the time of the button', function () {
    $load = Load::factory()->open()->create();
    $driver = driverFor($load);
    $trip = app(AcceptLoad::class)($load, $driver, asDriver($driver))->shipment;
    $this->travel(2)->hours();
    $steps = "/api/v1/me/trips/{$trip->tracking_no}/steps";
    $this->actingAs($driver->user);

    $this->postJson($steps, ['step' => 'flying'])->assertJsonValidationErrors('step');
    $this->postJson($steps, ['step' => 'at_loading', 'latitude' => 91, 'longitude' => 0])->assertJsonValidationErrors('latitude');
    $this->postJson($steps, ['step' => 'arrived'])->assertConflict()->assertJsonPath('reason', 'needs_certificate');
    $this->postJson($steps, ['step' => 'at_loading', 'at' => '2027-03-10T10:30:00Z', 'latitude' => 34.93, 'longitude' => 43.48, 'accuracy' => 18.4], ['Idempotency-Key' => 's1'])
        ->assertOk()->assertJsonPath('data.status.value', 'at_loading')->assertJsonPath('data.next', null)->assertJsonPath('data.stages.1.at', '2027-03-10T10:30:00+00:00');
    expect($trip->events()->get()->last()->only('latitude', 'longitude', 'accuracy_m'))->toBe(['latitude' => '34.930000', 'longitude' => '43.480000', 'accuracy_m' => 18]);

    giveCertificate($trip);
    $this->getJson('/api/v1/me/trip')->assertJsonPath('data.next.value', 'at_border')->assertJsonPath('data.can_leave', false);
    $this->deleteJson("/api/v1/loads/{$load->id}/place")->assertConflict()->assertJsonPath('reason', 'too_late');
    // Over the border without pressing "at the border": shown as not reported.
    $this->postJson($steps, ['step' => 'in_transit'])->assertOk()->assertJsonPath('data.stages.3.state', 'skipped')->assertJsonPath('data.stages.4.state', 'now');

    // Another driver's trip is not there for them.
    $this->actingAs(driverFor($load)->user)->postJson($steps, ['step' => 'arrived'])->assertNotFound();
});

it('keeps the keys of two drivers apart', function () {
    $load = Load::factory()->open()->create();
    [$one, $two] = [driverFor($load), driverFor($load)];

    $this->actingAs($one->user)->postJson("/api/v1/loads/{$load->id}/place", [], ['Idempotency-Key' => 'same'])->assertOk();
    $this->actingAs($two->user)->postJson("/api/v1/loads/{$load->id}/place", [], ['Idempotency-Key' => 'same'])->assertOk();
    $this->postJson("/api/v1/loads/{$load->id}/place", [], ['Idempotency-Key' => str_repeat('x', 65)])->assertJsonValidationErrors('key');
    expect($load->refresh()->trucks_taken)->toBe(2);
});

it('says when a load is over', function () {
    $load = Load::factory()->open(1)->create();
    $driver = driverFor($load);
    app(AcceptLoad::class)($load, $other = driverFor($load), asDriver($other));
    $waiting = app(JoinWaitingList::class)($load, $driver, asDriver($driver));
    app(RunLoad::class)->cancel($load, Origin::staff(User::factory()->create()), 'ألغى الزبون');

    expect($waiting->refresh()->status)->toBe(PlaceStatus::Removed);
    $this->actingAs($driver->user)->getJson("/api/v1/loads/{$load->id}")->assertOk()->assertJsonPath('data.state', 'cancelled')->assertJsonPath('data.place', null)->assertJsonPath('data.refusal', null);
    $this->getJson('/api/v1/loads')->assertJsonCount(0, 'data');
    $this->postJson("/api/v1/loads/{$load->id}/place")->assertConflict()->assertJsonPath('reason', 'closed');
});

it('warns before a late cancellation', function () {
    $load = Load::factory()->open()->create(['loading_from' => '2027-03-11', 'loading_to' => '2027-03-12']);
    $driver = driverFor($load);
    $place = app(AcceptLoad::class)($load, $driver, asDriver($driver));

    $this->actingAs($driver->user)->getJson('/api/v1/me/trip')->assertJsonPath('data.leaving_is_late', true);
    expect(app(LeaveLoad::class)($place, asDriver($driver))->is_late)->toBeTrue();
});

it('does not tell a cargo company\'s driver what the company is paid', function () {
    $load = Load::factory()->open()->create();
    $driver = driverFor($load, ['organization_id' => Organization::factory()->carrier()->create()->id]);

    $this->actingAs($driver->user)->getJson('/api/v1/loads')->assertJsonPath('data.0.number', $load->id)->assertJsonPath('data.0.pay', null);
    app(AcceptLoad::class)($load, $driver, asDriver($driver));
    $this->getJson('/api/v1/me/trip')->assertJsonPath('data.load', $load->id)->assertJsonPath('data.pay', null);
});
