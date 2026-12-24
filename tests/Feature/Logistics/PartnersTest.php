<?php

use App\Enums\CertificateStatus;
use App\Enums\DriverStatus;
use App\Enums\LoadStatus;
use App\Enums\OrganizationStatus;
use App\Enums\OrganizationType;
use App\Enums\PaymentMethod;
use App\Enums\PlaceStatus;
use App\Enums\ReadingStatus;
use App\Enums\ShipmentEventType;
use App\Enums\ShipmentStatus;
use App\Enums\Source;
use App\Livewire\Account\Certificates;
use App\Livewire\Account\Drivers;
use App\Livewire\Account\Loads;
use App\Livewire\Account\Orders;
use App\Livewire\Account\Requests;
use App\Livewire\Account\Trips;
use App\Livewire\Account\Truck;
use App\Livewire\Account\Trucks;
use App\Loads\AcceptLoad;
use App\Loads\JoinWaitingList;
use App\Loads\LeaveLoad;
use App\Models\Driver;
use App\Models\Load;
use App\Models\LoadingCertificate;
use App\Models\LoadPlace;
use App\Models\Order;
use App\Models\Organization;
use App\Models\SheetImport;
use App\Models\Shipment;
use App\Models\Site;
use App\Notifications\DriverNews;
use App\Partners\Partners;
use App\Shipments\ExpectedArrival;
use App\Shipments\MoveShipment;
use App\Shipments\Pay\PayDriver;
use App\Shipments\SetExpectedArrival;
use App\Support\Origin;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;
use Tests\Support\Spreadsheet;

beforeEach(function () {
    $this->refreshApplicationWithLocale('ar');
    openPhoneLogin();
    Storage::fake('local');
});

/** A merchant's truck: an order, a driver on the road to them, at the given stage. */
function merchantTruck(Organization $merchant, ShipmentStatus $status = ShipmentStatus::Assigned, array $with = []): Shipment
{
    $order = Order::factory()->create(['merchant_id' => $merchant->id]);

    return Shipment::factory()->driven($status)->create(['order_id' => $order->id, 'product_id' => $order->product_id, 'destination_site_id' => $order->destination_site_id, 'driver_fee' => 1250, ...$with]);
}

/** A cargo company, and a driver of it who can take the load. */
function carrierFor(Load $load): array
{
    $company = Organization::factory()->carrier()->create();

    return [$company, driverFor($load, ['organization_id' => $company->id, 'full_name' => 'سائق الشركة'])];
}

/** A manufacturer with a site, and a truck on its way there. */
function manufacturerTruck(array $with = []): array
{
    $company = Organization::factory()->create(['type' => OrganizationType::Manufacturer]);
    $site = Site::factory()->create(['organization_id' => $company->id, 'name' => 'مصنع تجريبي']);

    return [$company, $site, Shipment::factory()->driven(ShipmentStatus::AtLoading)->create(['loading_site_id' => $site->id, ...$with])];
}

// Who may open what.

it('opens the first page of the company, and asks everyone else to sign in', function (OrganizationType $type, string $first) {
    $company = Organization::factory()->create(['type' => $type]);
    Order::factory()->create(['merchant_id' => $company->id]);
    $page = route('account.page', [$company, $first]);

    $this->get(route('account'))->assertOk()->assertSee(__('account.send'));
    $this->get($page)->assertRedirect(route('account'));
    asPartner($company);
    $this->get(route('account'))->assertRedirect($page);
    $this->get($page)->assertOk()->assertSee($company->name)->assertSee('noindex', false);
})->with([[OrganizationType::Merchant, 'orders'], [OrganizationType::Carrier, 'loads'], [OrganizationType::Manufacturer, 'trucks']]);

it('has only the pages of its kind', function () {
    $carrier = Organization::factory()->carrier()->create();
    asPartner($carrier);

    foreach (['loads', 'trips', 'drivers'] as $page) {
        $this->get(route('account.page', [$carrier, $page]))->assertOk();
    }
    foreach (['orders', 'requests', 'trucks', 'certificates', 'nothing'] as $page) {
        $this->get(route('account.page', [$carrier, $page]))->assertNotFound();
    }
});

it('never opens another company\'s account', function () {
    $mine = Organization::factory()->create();
    $theirs = Organization::factory()->create();
    $truck = merchantTruck($theirs);
    asPartner($mine);

    $this->get(route('account.page', [$theirs, 'orders']))->assertNotFound();
    $this->get(route('account.truck', [$theirs, $truck->tracking_no]))->assertNotFound();
    // Nor with the own company in the address.
    $this->get(route('account.truck', [$mine, $truck->tracking_no]))->assertNotFound();
    $this->get(route('account.receipt', [$mine, $truck->tracking_no]))->assertNotFound();
    Livewire::test(Orders::class, ['company' => $theirs])->assertForbidden();
    Livewire::test(Truck::class, ['company' => $mine, 'tracking' => $truck->tracking_no])->assertNotFound();
});

it('is closed to staff, to drivers alone, to unconfirmed phones and to suspended people', function () {
    $company = Organization::factory()->create();
    $page = route('account.page', [$company, 'orders']);
    $user = asPartner($company);
    $this->get($page)->assertOk();

    $user->forceFill(['phone_verified_at' => null])->save();
    expect(Partners::find($user->refresh(), $company->id))->toBeNull();
    $user->forceFill(['phone_verified_at' => now(), 'suspended_at' => now()])->save();
    $this->actingAs($user->refresh())->get($page)->assertRedirect(route('account'));

    $staff = staff('owner');
    $company->users()->attach($staff);
    $this->actingAs($staff)->get($page)->assertRedirect(route('account'));

    $driver = Driver::factory()->complete(DriverStatus::Approved)->create();
    $this->actingAs($driver->user)->get($page)->assertNotFound();
    $this->actingAs($driver->user)->get(route('account'))->assertOk()->assertSee(__('partners.empty.driver_title'));
});

it('shuts at once when a person is taken off, or the company is suspended, also for an open page', function () {
    $load = Load::factory()->open()->create();
    [$company, $driver] = carrierFor($load);
    $user = asPartner($company);
    $page = Livewire::test(Loads::class, ['company' => $company])->call('choose', $load->id)->set('driver', $driver->id);

    $company->users()->detach($user);
    $page->call('take')->assertForbidden();
    expect($load->places()->count())->toBe(0);

    $company->users()->attach($user);
    $company->update(['status' => OrganizationStatus::Suspended]);
    $this->get(route('account.page', [$company, 'loads']))->assertNotFound();
});

it('asks for a new code after a month, also on a page that was left open', function () {
    $company = Organization::factory()->create();
    $user = asPartner($company);
    $user->forceFill(['last_login_at' => now()->subDays(29)])->save();
    $open = Livewire::test(Orders::class, ['company' => $company])->assertOk();
    $this->get(route('account.page', [$company, 'orders']))->assertOk();

    $user->forceFill(['last_login_at' => now()->subDays(31)])->save();
    $open->call('$refresh')->assertStatus(419);
    $this->get(route('account.page', [$company, 'orders']))->assertRedirect(route('account'));
    $this->assertGuest();
    $this->get(route('account'))->assertOk()->assertSee(__('account.send'));
});

it('waits for our approval, except for a merchant\'s requests', function (OrganizationType $type, bool $opens) {
    $company = Organization::factory()->create(['type' => $type, 'status' => OrganizationStatus::Pending]);
    expect(Partners::of(asPartner($company)))->toHaveCount($opens ? 1 : 0);
})->with([[OrganizationType::Merchant, true], [OrganizationType::Carrier, false], [OrganizationType::Manufacturer, false]]);

it('is closed when the feature is off', function () {
    $company = Organization::factory()->create();
    asPartner($company);
    config(['sarh.features.client_portal' => false]);
    $this->get(route('account'))->assertNotFound();
    $this->get(route('account.page', [$company, 'orders']))->assertNotFound();
});

it('signs out', function () {
    $company = Organization::factory()->create();
    asPartner($company);
    $this->post(route('account.sign-out'))->assertRedirect(route('account'));
    $this->assertGuest();
});

it('lets one person work for several companies', function () {
    $first = Organization::factory()->create(['name' => 'الشركة الأولى']);
    $second = Organization::factory()->carrier()->create(['name' => 'الشركة الثانية']);
    $second->users()->attach(asPartner($first));
    $this->get(route('account.page', [$second, 'loads']))->assertOk()->assertSee('الشركة الأولى')->assertSee(route('account.page', [$first, 'orders']), false);
});

// Merchants.

it('shows a merchant how much has arrived and which trucks are on the way', function () {
    $merchant = Organization::factory()->create();
    $trip = merchantTruck($merchant, ShipmentStatus::AtLoading);
    $order = $trip->order;
    $order->update(['quantity_kg' => 100000]);
    giveCertificate($trip, ['netKg' => 34500]);
    merchantTruck($merchant, ShipmentStatus::Closed, ['received_kg' => 34000, 'delivery_confirmed_at' => now()])->update(['order_id' => $order->id]);
    $cancelled = merchantTruck($merchant, ShipmentStatus::Cancelled);
    $cancelled->update(['order_id' => $order->id]);
    $other = merchantTruck(Organization::factory()->create());
    asPartner($merchant);

    Livewire::test(Orders::class, ['company' => $merchant])
        ->assertSee($trip->tracking_no)->assertSee($order->reference)
        ->assertDontSee($other->tracking_no)->assertDontSee($cancelled->tracking_no)
        ->assertSee(__('partners.orders.progress', ['delivered' => '34 طن', 'moving' => '34.5 طن', 'total' => '100 طن']))
        ->assertSee(__('partners.orders.trucks', ['done' => 1, 'total' => 2]));
});

it('never shows a merchant the driver, the supplier or a price', function () {
    $merchant = Organization::factory()->create();
    $trip = merchantTruck($merchant, ShipmentStatus::AtLoading);
    $trip->loadingSite->update(['name' => 'مصنع سري', 'contact_name' => 'مدير المصنع', 'contact_phone_e164' => '+9647700000009']);
    $trip->driver->update(['full_name' => 'اسم السائق']);
    giveCertificate($trip, ['driverName' => 'اسم السائق']);
    app(PayDriver::class)($trip->refresh(), '100', PaymentMethod::cases()[0], now(), Origin::staff(staff('owner')));
    asPartner($merchant);

    foreach ([$this->get(route('account.page', [$merchant, 'orders'])), $this->get(route('account.truck', [$merchant, $trip->tracking_no]))] as $page) {
        $page->assertOk()->assertSee($trip->tracking_no)->assertSee($trip->plate);
        foreach (['مصنع سري', 'مدير المصنع', 'اسم السائق', '1,250', '7700000009', $trip->driver->user->phone_e164] as $secret) {
            $page->assertDontSee($secret);
        }
    }
});

it('shows a truck\'s stages, weights, certificate and receipt', function () {
    $merchant = Organization::factory()->create();
    $trip = merchantTruck($merchant, ShipmentStatus::AtLoading);
    giveCertificate($trip, ['number' => 'B-77', 'netKg' => 34810, 'volumeL' => 34465, 'seals' => ['991', '992']]);
    $paper = $trip->papers()->create(['kind' => 'receipt', 'status' => ReadingStatus::Kept, 'source' => 'app', 'created_by' => $trip->driver->user_id]);
    $photo = UploadedFile::fake()->image('receipt.jpg', 60, 60);
    $paper->keepPhoto($photo->getPathname());
    asPartner($merchant);

    Livewire::test(Truck::class, ['company' => $merchant, 'tracking' => $trip->tracking_no])
        ->assertSeeHtml('data-step="loaded" data-state="now"')->assertSee('B-77')->assertSee('991, 992')->assertSee('34.81 طن')
        ->assertSee(__('partners.truck.receipt'))->assertDontSeeHtml('data-confirm');
    $this->get(route('account.receipt', [$merchant, $trip->tracking_no]))->assertOk()->assertHeader('Cache-Control', 'no-store, private');
});

it('lets the merchant say what arrived, once, and tells the office', function () {
    $staff = staff('owner');
    $merchant = Organization::factory()->create();
    $trip = merchantTruck($merchant, ShipmentStatus::AtLoading);
    giveCertificate($trip, ['netKg' => 34000]);
    app(MoveShipment::class)($trip->refresh(), ShipmentStatus::Arrived, Origin::staff($staff));
    $user = asPartner($merchant);

    $page = Livewire::test(Truck::class, ['company' => $merchant, 'tracking' => $trip->tracking_no])->assertSeeHtml('data-confirm')
        ->call('confirm')->assertHasErrors(['received', 'seals'])
        ->set('received', '3')->set('seals', '0')->call('confirm')->assertHasNoErrors('seals');
    expect($trip->refresh()->received_kg)->toBe(3000);
    $trip->update(['delivery_confirmed_at' => null, 'received_kg' => null]);

    $page->set('received', '٣٣٫٥')->set('note', 'سيل مفتوح')->call('confirm')->assertHasNoErrors()->assertDispatched('toast', type: 'success')->assertSeeHtml('data-confirmed');
    expect($trip->refresh()->only('status', 'received_kg', 'seals_intact', 'delivery_note', 'delivery_confirmed_by'))
        ->toBe(['status' => ShipmentStatus::Delivered, 'received_kg' => 33500, 'seals_intact' => false, 'delivery_note' => 'سيل مفتوح', 'delivery_confirmed_by' => $user->id])
        ->and($trip->events()->reorder('id', 'desc')->first()->source)->toBe(Source::Company);

    $page->call('confirm')->assertDispatched('toast', message: __('refusals.company.delivery_done'), type: 'warning');

    // One bell for the office, in red: 1.47% is missing and a seal was open.
    $bells = $staff->notifications()->get()->pluck('data')->filter(fn (array $bell): bool => str_contains($bell['title'], $trip->tracking_no));
    expect($bells->last()['iconColor'])->toBe('danger')->and($bells->first()['body'].$bells->last()['body'])->toContain('سيل مفتوح')
        ->and($bells->where('title', __('shipments.notify.delivered', ['tracking' => $trip->tracking_no], 'ar')))->toBeEmpty();
});

it('takes a delivery that nobody weighed, and refuses one that has not arrived', function () {
    $merchant = Organization::factory()->create();
    $trip = merchantTruck($merchant, ShipmentStatus::Arrived);
    $early = merchantTruck($merchant, ShipmentStatus::InTransit);
    asPartner($merchant);

    Livewire::test(Truck::class, ['company' => $merchant, 'tracking' => $trip->tracking_no])->set('notWeighed', true)->set('seals', '1')->call('confirm')->assertHasNoErrors();
    expect($trip->refresh()->only('received_kg', 'seals_intact'))->toBe(['received_kg' => null, 'seals_intact' => true])->and($trip->delivery_confirmed_at)->not->toBeNull();
    Livewire::test(Truck::class, ['company' => $merchant, 'tracking' => $early->tracking_no])->set('received', '34')->set('seals', '1')->call('confirm')->assertDispatched('toast', type: 'warning');
    expect($early->refresh()->delivery_confirmed_at)->toBeNull();
});

it('refuses a weight that no truck can have', function (string $written) {
    $merchant = Organization::factory()->create();
    $trip = merchantTruck($merchant, ShipmentStatus::Arrived);
    asPartner($merchant);
    Livewire::test(Truck::class, ['company' => $merchant, 'tracking' => $trip->tracking_no])->set('received', $written)->set('seals', '1')->call('confirm')->assertHasErrors('received');
})->with(['0', '33900', 'abc', '-5']);

// The day a truck should arrive.

it('works out the day from the last trips on the road, and says nothing without enough of them', function () {
    $this->travelTo('2026-12-23 09:00:00');
    $trip = Shipment::factory()->driven(ShipmentStatus::AtLoading)->create();
    $before = function (int $days) use ($trip): void {
        $past = Shipment::factory()->driven(ShipmentStatus::Delivered)->create($trip->only('loading_site_id', 'destination_site_id', 'product_id'));
        foreach ([['loaded', '2026-12-01 08:00:00'], ['arrived', Carbon::parse('2026-12-01 08:00:00')->addDays($days)->subHour()]] as [$to, $at]) {
            $past->events()->create(['type' => 'status', 'to_status' => $to, 'source' => 'app', 'occurred_at' => $at]);
        }
    };
    $before(4);
    $before(6);
    expect(ExpectedArrival::of($trip->refresh()))->toBeNull();

    $before(5);
    Cache::flush();
    giveCertificate($trip);
    $expected = ExpectedArrival::of($trip->refresh());
    expect($expected->day->toDateString())->toBe('2026-12-28')->and($expected->isUsual)->toBeTrue();

    // Once the day has passed nothing is promised any more.
    $this->travelTo('2026-12-30 09:00:00');
    expect(ExpectedArrival::of($trip->refresh()))->toBeNull();
});

it('prefers the day our staff said, and keeps it in the history', function () {
    $merchant = Organization::factory()->create();
    $trip = merchantTruck($merchant, ShipmentStatus::InTransit);
    $by = Origin::staff(staff('admin'));
    app(SetExpectedArrival::class)($trip, now()->addDays(2), $by);
    app(SetExpectedArrival::class)($trip, now()->addDays(2), $by);

    $expected = ExpectedArrival::of($trip->refresh());
    expect($expected->day->toDateString())->toBe(now()->addDays(2)->toDateString())->and($expected->isUsual)->toBeFalse()
        ->and($trip->events()->where('type', ShipmentEventType::Expected)->count())->toBe(1);
    asPartner($merchant);
    Livewire::test(Truck::class, ['company' => $merchant, 'tracking' => $trip->tracking_no])->assertSeeHtml('data-expected')->assertDontSee(__('partners.truck.usual'));

    $trip->update(['status' => ShipmentStatus::Arrived]);
    expect(ExpectedArrival::of($trip->refresh()))->toBeNull()
        ->and(refusal(fn () => app(SetExpectedArrival::class)($trip, null, $by)))->not->toBeNull();
});

// Cargo companies.

it('takes a place for a driver of the company, who is told', function () {
    $load = Load::factory()->open(2)->create();
    [$company, $driver] = carrierFor($load);
    // They do not use the app much: the switch is off, and the company asked them.
    $driver->update(['is_available' => false]);
    $user = asPartner($company);

    Livewire::test(Loads::class, ['company' => $company])->assertSee('1,250')
        ->call('take')->assertHasErrors('load')
        ->call('choose', $load->id)->call('take')->assertHasErrors('driver')
        ->set('driver', $driver->id)->call('take')->assertHasNoErrors()->assertDispatched('toast', type: 'success')->assertSeeHtml('data-place="taken"');

    $trip = $driver->liveTrip();
    expect($trip->carrier_id)->toBe($company->id)->and($trip->load_id)->toBe($load->id)
        ->and($load->places()->sole()->only('status', 'source', 'created_by'))->toBe(['status' => PlaceStatus::Taken, 'source' => Source::Company, 'created_by' => $user->id])
        ->and($driver->user->notifications()->where('type', DriverNews::class)->get()->pluck('data.kind')->all())->toContain('trip_given');
});

it('says so when a place is gone before the company presses', function () {
    $load = Load::factory()->open()->create();
    [$company, $driver] = carrierFor($load);
    $place = app(AcceptLoad::class)($load, $driver, asDriver($driver));
    asPartner($company);
    $page = Livewire::test(Loads::class, ['company' => $company])->assertSeeHtml('data-place="taken"');
    app(LeaveLoad::class)($place, asDriver($driver));

    foreach (['leave', 'accept'] as $press) {
        $page->call($press, $place->id)->assertOk()->assertDispatched('toast', type: 'info', message: __('partners.loads.gone', ['name' => $driver->full_name]))->assertDontSeeHtml('data-place=');
    }
});

it('lets a company act only for its own drivers', function () {
    $load = Load::factory()->open()->create();
    [$company] = carrierFor($load);
    $stranger = driverFor($load, ['full_name' => 'سائق غريب']);
    $place = app(AcceptLoad::class)($load, $stranger, asDriver($stranger));
    asPartner($company);

    $page = Livewire::test(Loads::class, ['company' => $company])->call('choose', $load->id)->assertDontSee('سائق غريب')
        ->set('driver', $stranger->id)->call('take')->assertHasErrors('driver');
    $page->call('leave', $place->id)->assertNotFound();
    Livewire::test(Loads::class, ['company' => $company])->call('accept', $place->id)->assertNotFound();
    Livewire::test(Drivers::class, ['company' => $company])->assertSee('سائق الشركة')->assertDontSee('سائق غريب');
    expect($place->refresh()->status)->toBe(PlaceStatus::Taken);
});

it('shows the loads the company may know about', function () {
    $open = Load::factory()->open()->create();
    [$company, $driver] = carrierFor($open);
    $chosen = Load::factory()->open()->create(['audience' => 'chosen']);
    $forUs = Load::factory()->open()->create(['audience' => 'chosen']);
    $forUs->chosenDrivers()->attach($driver);
    $draft = Load::factory()->create();
    asPartner($company);

    Livewire::test(Loads::class, ['company' => $company])
        ->assertSeeHtml("data-load=\"{$open->id}\"")->assertSeeHtml("data-load=\"{$forUs->id}\"")
        ->assertDontSeeHtml("data-load=\"{$chosen->id}\"")->assertDontSeeHtml("data-load=\"{$draft->id}\"")
        ->call('choose', $chosen->id)->set('driver', $driver->id)->call('take')->assertHasErrors('load');
});

it('says why a driver cannot take a load', function () {
    $load = Load::factory()->open()->create();
    [$company, $driver] = carrierFor($load);
    $driver->products()->detach();
    asPartner($company);

    $page = Livewire::test(Loads::class, ['company' => $company])->call('choose', $load->id)
        ->assertSee(__('refusals.company.wrong_product', ['product' => $load->product->localized('name')->text]));
    // Someone who presses past the greyed-out choice hears the same.
    $page->set('driver', $driver->id)->call('take')->assertDispatched('toast', type: 'warning');
    expect(LoadPlace::count())->toBe(0);
});

it('waits for a place, is offered one and takes it', function () {
    $this->travelTo(now('Asia/Baghdad')->setTime(11, 0));
    $load = Load::factory()->open(1)->create();
    [$company, $driver] = carrierFor($load);
    $first = driverFor($load);
    $taken = app(AcceptLoad::class)($load, $first, asDriver($first));
    asPartner($company);

    $page = Livewire::test(Loads::class, ['company' => $company])->call('choose', $load->id)->set('driver', $driver->id)
        ->call('wait')->assertHasNoErrors()->assertSeeHtml('data-place="waiting"')->assertSee(__('partners.loads.position', ['number' => 1]));
    app(LeaveLoad::class)($taken, asDriver($first));
    $place = $load->places()->where('driver_id', $driver->id)->sole();
    expect($place->status)->toBe(PlaceStatus::Offered);
    $page->call('$refresh')->assertSeeHtml('data-place="offered"')->call('accept', $place->id)->assertDispatched('toast', type: 'success');
    expect($place->refresh()->status)->toBe(PlaceStatus::Taken)->and($load->refresh()->status)->toBe(LoadStatus::Filled);
});

it('tells the driver when the company had taken over their own waiting place', function () {
    $this->travelTo(now('Asia/Baghdad')->setTime(11, 0));
    $load = Load::factory()->open(1)->create();
    [$company, $driver] = carrierFor($load);
    $first = driverFor($load);
    $taken = app(AcceptLoad::class)($load, $first, asDriver($first));
    $place = app(JoinWaitingList::class)($load, $driver, asDriver($driver));
    app(LeaveLoad::class)($taken, asDriver($first));
    asPartner($company);

    Livewire::test(Loads::class, ['company' => $company])->call('accept', $place->id);
    expect($place->refresh()->source)->toBe(Source::Company)
        ->and($driver->user->notifications->pluck('data.kind')->all())->toContain('trip_given');
});

it('gives a place back before loading, and the driver and the office hear of it', function () {
    $staff = staff('owner');
    $load = Load::factory()->open()->create(['loading_from' => now(), 'loading_to' => now()->addDay()]);
    [$company, $driver] = carrierFor($load);
    asPartner($company);
    $page = Livewire::test(Loads::class, ['company' => $company])->call('choose', $load->id)->set('driver', $driver->id)->call('take');
    $place = $load->places()->sole();
    $page->call('leave', $place->id)->assertDispatched('toast', type: 'success');

    expect($place->refresh()->only('status', 'is_late'))->toBe(['status' => PlaceStatus::Removed, 'is_late' => true])
        ->and($place->shipment->status)->toBe(ShipmentStatus::Cancelled)
        ->and($driver->user->notifications->pluck('data.kind')->all())->toContain('trip_cancelled')
        ->and($staff->notifications()->count())->toBe(1);
});

it('cannot give back a truck that is loaded', function () {
    $load = Load::factory()->open()->create();
    [$company, $driver] = carrierFor($load);
    $place = app(AcceptLoad::class)($load, $driver, asDriver($driver));
    app(MoveShipment::class)($place->shipment, ShipmentStatus::AtLoading, asDriver($driver));
    giveCertificate($place->shipment->refresh());
    asPartner($company);

    Livewire::test(Loads::class, ['company' => $company])->assertDontSeeHtml('data-give-up')->call('leave', $place->id)
        ->assertDispatched('toast', message: __('refusals.company.too_late'), type: 'warning');
    expect($place->refresh()->status)->toBe(PlaceStatus::Taken);
});

it('shows a company what it is owed and paid, for the trips made while the driver worked for it', function () {
    $company = Organization::factory()->carrier()->create();
    $driver = Driver::factory()->complete(DriverStatus::Approved)->create(['organization_id' => $company->id]);
    $trip = Shipment::factory()->driven(ShipmentStatus::Delivered, $driver)->create(['driver_fee' => 1250, 'delivered_at' => now()]);
    $second = Shipment::factory()->driven(ShipmentStatus::Closed, $driver)->create(['driver_fee' => 700.50, 'delivered_at' => now()]);
    app(PayDriver::class)($trip, '250', PaymentMethod::cases()[0], now(), Origin::staff(staff('owner')));
    $driver->update(['organization_id' => null]);
    $later = Shipment::factory()->driven(ShipmentStatus::Delivered, $driver->refresh())->create(['driver_fee' => 999]);
    asPartner($company);

    Livewire::test(Trips::class, ['company' => $company])->assertSee($trip->tracking_no)->assertSee($second->tracking_no)->assertDontSee($later->tracking_no)
        ->assertSee('1,700.50')->assertSee(trans_choice('partners.trips.due_trips', 2))->assertSeeHtml('data-pay="part"')->assertSeeHtml('data-pay="due"');
});

it('leads to the older trips on the next page', function () {
    $company = Organization::factory()->carrier()->create();
    Shipment::factory()->count(21)->create(['status' => ShipmentStatus::Closed, 'carrier_id' => $company->id, 'delivered_at' => now()]);
    asPartner($company);
    $page = route('account.page', [$company, 'trips']);
    $this->get($page)->assertOk()->assertSee("href=\"{$page}?page=2\"", false);
    expect(substr_count((string) $this->get("{$page}?page=2")->assertOk()->getContent(), 'data-trip='))->toBe(1);
});

it('lists the company\'s drivers without their ID numbers', function () {
    $load = Load::factory()->open()->create();
    [$company, $driver] = carrierFor($load);
    $driver->update(['licence_expires_on' => now()->subDay()]);
    Driver::factory()->complete()->create(['organization_id' => $company->id, 'full_name' => 'سائق جديد']);
    Driver::factory()->create(['organization_id' => $company->id, 'full_name' => 'لم يكمل']);
    asPartner($company);

    Livewire::test(Drivers::class, ['company' => $company])->assertSee('سائق جديد')->assertSeeHtml('data-state="pending"')->assertDontSee('لم يكمل')
        ->assertSee($driver->vehicle->plate())->assertSee(now()->subDay()->format('Y-m-d'))
        ->assertDontSee((string) $driver->privateDetails->national_id)->assertDontSee('TEST-1234');
});

// Manufacturers.

it('writes a certificate for a truck, which is loaded then', function () {
    [$company, , $trip] = manufacturerTruck();
    $user = asPartner($company);

    Livewire::test(Trucks::class, ['company' => $company])->assertSee($trip->plate)->assertSee($trip->driver->full_name)
        ->call('write', $trip->tracking_no)->assertSet('form.issued_on', now('Asia/Baghdad')->toDateString())
        ->set('form.issued_on', '')->call('save')->assertHasErrors(['form.number', 'form.issued_on', 'form.weight'])
        ->set('form.number', 'أ-١٢')->set('form.issued_on', now('Asia/Baghdad')->toDateString())->set('form.weight', '34.2')->set('form.volume', '34000')
        ->set('form.seals', '71 72')->set('form.left_at', '00:01')->call('save')->assertHasNoErrors()->assertDispatched('toast', type: 'success')
        ->assertSet('open', null)->assertDontSee($trip->plate);

    $certificate = $trip->certificate()->sole();
    expect($certificate->only('status', 'net_kg', 'volume_l', 'seals', 'created_by'))->toBe(['status' => CertificateStatus::Confirmed, 'net_kg' => 34200, 'volume_l' => 34000, 'seals' => ['71', '72'], 'created_by' => $user->id])
        ->and($certificate->certificate_no)->toBe('أ-12')->and($trip->refresh()->status->isBeforeLoading())->toBeFalse();
    Livewire::test(Certificates::class, ['company' => $company])->assertSee('أ-12');
});

it('keeps the form open for a number that was used, and sends a doubtful weight to our staff', function () {
    $staff = staff('owner');
    [$company, $site, $trip] = manufacturerTruck();
    $done = Shipment::factory()->driven(ShipmentStatus::AtLoading)->create(['loading_site_id' => $site->id]);
    giveCertificate($done, ['number' => 'B-1']);
    asPartner($company);

    $page = Livewire::test(Trucks::class, ['company' => $company])->call('write', $trip->tracking_no)
        ->set('form.number', 'B-1')->set('form.weight', '34000')->call('save')->assertHasErrors('form.number')->assertSet('open', $trip->tracking_no);
    $page->set('form.number', 'B-2')->set('form.weight', '20')->call('save')->assertHasNoErrors()->assertDispatched('toast', type: 'info')->assertSeeHtml('data-state="checking"');
    expect($trip->certificate()->sole()->only('certificate_no', 'status'))->toBe(['certificate_no' => 'B-2', 'status' => CertificateStatus::NeedsReview]);
    // They see their mistake and put it right themselves.
    $page->call('write', $trip->tracking_no)->assertSet('form.weight', '20000')->set('form.weight', '34')->call('save')->assertDispatched('toast', type: 'success');
    expect($trip->certificate()->sole()->isConfirmed())->toBeTrue()->and($staff->notifications()->count())->toBeGreaterThan(0);
});

it('says so when a truck got its certificate from someone else meanwhile', function () {
    [$company, , $trip] = manufacturerTruck();
    asPartner($company);
    $first = Livewire::test(Trucks::class, ['company' => $company]);
    $second = Livewire::test(Trucks::class, ['company' => $company])->call('write', $trip->tracking_no)->set('form.number', 'B-2')->set('form.weight', '34');
    giveCertificate($trip, ['number' => 'B-1']);

    $first->call('write', $trip->tracking_no)->assertOk()->assertSet('open', null)->assertDispatched('toast', type: 'info', message: __('partners.trucks.not_waiting'));
    $second->call('save')->assertOk()->assertSet('open', null)->assertDispatched('toast', type: 'info', message: __('partners.trucks.not_waiting'));
    expect($trip->certificate()->sole()->certificate_no)->toBe('B-1');
});

it('refuses a time that no clock shows', function (string $time) {
    [$company, , $trip] = manufacturerTruck();
    asPartner($company);
    Livewire::test(Trucks::class, ['company' => $company])->call('write', $trip->tracking_no)
        ->set('form.number', 'B-1')->set('form.weight', '34')->set('form.left_at', $time)->call('save')->assertHasErrors('form.left_at');
    expect(LoadingCertificate::count())->toBe(0);
})->with(['25:70', '٢٤:٣٠', '9:75']);

it('still asks our staff about another driver in their file when they save the form again', function () {
    [$company, , $trip] = manufacturerTruck();
    asPartner($company);
    giveCertificate($trip, ['number' => 'B-1', 'driverName' => 'شخص مختلف تماماً']);
    Livewire::test(Trucks::class, ['company' => $company])->call('write', $trip->tracking_no)->call('save')->assertDispatched('toast', type: 'info');

    expect($trip->certificate()->sole()->only('status', 'driver_name'))->toBe(['status' => CertificateStatus::NeedsReview, 'driver_name' => 'شخص مختلف تماماً']);
});

it('refuses what is not a date, a weight, a volume or a time', function () {
    [$company, , $trip] = manufacturerTruck();
    asPartner($company);
    Livewire::test(Trucks::class, ['company' => $company])->call('write', $trip->tracking_no)
        ->set('form', ['number' => 'B-1', 'issued_on' => 'أمس', 'weight' => '500', 'volume' => 'كثير', 'seals' => '', 'left_at' => 'الظهر'])
        ->call('save')->assertHasErrors(['form.issued_on', 'form.weight', 'form.volume', 'form.left_at']);
    Livewire::test(Trucks::class, ['company' => $company])->call('write', $trip->tracking_no)
        ->set('form.number', 'B-1')->set('form.weight', '34')->set('form.left_at', '25:99')->call('save')->assertHasErrors(['form.left_at']);
    expect(LoadingCertificate::count())->toBe(0);
});

it('never shows a manufacturer another one\'s trucks, a price or the merchant\'s contacts', function () {
    $order = Order::factory()->create();
    $order->merchant->update(['name' => 'تاجر تجريبي', 'contact_name' => 'مدير التاجر', 'contact_phone_e164' => '+962790000077']);
    [$company, , $trip] = manufacturerTruck(['order_id' => $order->id, 'driver_fee' => 1250]);
    [, , $other] = manufacturerTruck();
    giveCertificate($other, ['number' => 'OTHER-9']);
    [, , $waiting] = manufacturerTruck();
    asPartner($company);

    $page = $this->get(route('account.page', [$company, 'trucks']))->assertOk()->assertSee($trip->plate)->assertSee('تاجر تجريبي');
    foreach (['مدير التاجر', '790000077', '1,250', $waiting->tracking_no, $trip->driver->user->phone_e164] as $secret) {
        $page->assertDontSee($secret);
    }
    $this->get(route('account.page', [$company, 'certificates']))->assertOk()->assertDontSee('OTHER-9');
    Livewire::test(Trucks::class, ['company' => $company])->call('write', $waiting->tracking_no)->assertNotFound();
});

it('downloads the sheet, takes it back filled and shows the result of every row', function () {
    [$company, $site, $trip] = manufacturerTruck();
    asPartner($company);
    $page = Livewire::test(Trucks::class, ['company' => $company])->assertSet('site', $site->id);
    $download = $page->call('download');
    $file = tempnam(sys_get_temp_dir(), 'sheet').'.xlsx';
    file_put_contents($file, base64_decode((string) data_get($download->effects, 'download.content')));

    $reader = new Reader;
    $reader->open($file);
    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            $rows[] = $row->toArray();
        }
    }
    $reader->close();
    [$heads, $line] = $rows;
    foreach (['رقم البوجر' => 'X-55', 'تاريخ البوجر' => now('Asia/Baghdad')->toDateString()] as $head => $value) {
        $line[array_search($head, $heads, true)] = $value;
    }
    $line[array_search(__('certificates.sheet.columns.weight', [], 'ar'), $heads, true)] = 34100;
    $writer = new Writer;
    $writer->openToFile($file);
    $writer->addRow(Row::fromValues($heads));
    $writer->addRow(Row::fromValues($line));
    $writer->close();

    $page->call('send')->assertHasErrors('file')
        ->set('file', UploadedFile::fake()->createWithContent('بواجر.xlsx', (string) file_get_contents($file)))->call('send')->assertHasNoErrors()
        ->assertSeeHtml('data-result="confirmed"')->assertSee('X-55');
    expect($trip->certificate()->sole()->certificate_no)->toBe('X-55')->and(SheetImport::sole()->source)->toBe(Source::Excel);
    Livewire::test(Certificates::class, ['company' => $company])->assertSee('بواجر.xlsx');
});

it('says so when nothing was written in the sheet, and in words for the manufacturer when a row differs', function () {
    [$company, $site, $trip] = manufacturerTruck();
    asPartner($company);
    $heads = ['رقم البوجر', 'تاريخ البوجر', 'وزن بالطن', 'رقم الشحنة'];
    $file = fn (array ...$rows) => UploadedFile::fake()->createWithContent('sheet.xlsx', (string) Storage::disk('local')->get(Spreadsheet::store([$heads, ...$rows])));

    $page = Livewire::test(Trucks::class, ['company' => $company])
        ->set('file', $file(['', '', '', $trip->tracking_no]))->call('send')->assertHasNoErrors()->assertSee(__('certificates.sheet.nothing'));
    // The result of that file does not stay under the error of the next one.
    $page->set('file', UploadedFile::fake()->createWithContent('other.xlsx', 'not a zip'))->call('send')->assertHasErrors('file')->assertDontSeeHtml('data-report');

    giveCertificate($trip, ['number' => 'B-1']);
    $page->set('file', $file(['B-1', now('Asia/Baghdad')->toDateString(), 30, $trip->tracking_no]))->call('send')->assertSeeHtml('data-result="refused"')
        ->assertSee(__('refusals.company.certificate_done', ['number' => 'B-1']))->assertDontSee(__('refusals.staff.certificate_done', ['number' => 'B-1']));
});

it('says so when the file is not a sheet, and keeps nothing of it', function () {
    [$company] = manufacturerTruck();
    asPartner($company);
    Livewire::test(Trucks::class, ['company' => $company])
        ->set('file', UploadedFile::fake()->create('photo.pdf', 10))->call('send')->assertHasErrors('file')
        ->set('file', UploadedFile::fake()->createWithContent('sheet.xlsx', 'not a zip'))->call('send')->assertHasErrors('file');
    expect(SheetImport::count())->toBe(0)->and(Storage::disk('local')->files('sheets'))->toBe([]);
});

// The requests page keeps working for a merchant with no order.

it('shows an empty account with the way on', function () {
    $company = Organization::factory()->create(['status' => OrganizationStatus::Pending]);
    asPartner($company);
    Livewire::test(Requests::class, ['company' => $company])->assertSee(__('account.pending'))->assertSee(__('account.empty_title'));
    Livewire::test(Orders::class, ['company' => $company])->assertSee(__('partners.orders.none'));
});
