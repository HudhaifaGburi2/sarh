<?php

use App\Enums\DriverStatus;
use App\Enums\LoadStatus;
use App\Enums\OrderStatus;
use App\Enums\OrganizationStatus;
use App\Enums\PlaceStatus;
use App\Enums\QuoteStatus;
use App\Enums\ShipmentStatus;
use App\Filament\Pages\ManageLogisticsSettings;
use App\Filament\Resources\Loads\LoadResource;
use App\Filament\Resources\Loads\Pages\CreateLoad;
use App\Filament\Resources\Loads\Pages\EditLoad;
use App\Filament\Resources\Loads\Pages\ViewLoad;
use App\Filament\Resources\Loads\RelationManagers\PlacesRelationManager;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Orders\Pages\CreateOrder;
use App\Filament\Resources\Orders\Pages\EditOrder;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Filament\Resources\Orders\RelationManagers\LoadsRelationManager;
use App\Filament\Resources\QuoteRequests\Pages\ViewQuoteRequest;
use App\Filament\Resources\Shipments\Pages\CreateShipment;
use App\Filament\Resources\Shipments\Pages\ViewShipment;
use App\Filament\Resources\Shipments\RelationManagers\ShipmentsRelationManager;
use App\Filament\Resources\Shipments\ShipmentResource;
use App\Loads\AcceptLoad;
use App\Loads\JoinWaitingList;
use App\Loads\LeaveLoad;
use App\Loads\RunLoad;
use App\Merchants\MerchantAccount;
use App\Models\Driver;
use App\Models\Load;
use App\Models\Order;
use App\Models\Organization;
use App\Models\Product;
use App\Models\QuoteRequest;
use App\Models\Shipment;
use App\Models\Site;
use App\Models\User;
use App\Settings\LogisticsSettings;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->travelTo('2027-03-10 09:00:00');
});

function transportAdmin(): User
{
    $user = staff('admin');
    $user->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
    test()->actingAs($user);

    return $user;
}

it('opens for admins, read-only for sales, and not for editors or drivers', function () {
    $load = Load::factory()->open()->create(['order_id' => Order::factory()->create()->id]);
    $trip = Shipment::factory()->driven()->create(['load_id' => $load->id, 'order_id' => $load->order_id]);
    $read = [
        LoadResource::getUrl(), OrderResource::getUrl(), ShipmentResource::getUrl(),
        LoadResource::getUrl('view', ['record' => $load]), OrderResource::getUrl('view', ['record' => $load->order_id]), ShipmentResource::getUrl('view', ['record' => $trip]),
    ];
    $write = [
        LoadResource::getUrl('create'), OrderResource::getUrl('create'), ShipmentResource::getUrl('create'),
        LoadResource::getUrl('edit', ['record' => $load]), OrderResource::getUrl('edit', ['record' => $load->order_id]),
    ];

    transportAdmin();
    foreach ([...$read, ...$write, ManageLogisticsSettings::getUrl()] as $url) {
        $this->get($url)->assertOk();
    }

    $this->actingAs(staff('sales'));
    foreach ($read as $url) {
        $this->get($url)->assertOk();
    }
    foreach ([...$write, ManageLogisticsSettings::getUrl()] as $url) {
        $this->get($url)->assertForbidden();
    }
    Livewire::test(ViewLoad::class, ['record' => $load->id])->assertActionHidden('add_driver')->assertActionHidden('cancel')->assertActionVisible('share');
    Livewire::test(ViewShipment::class, ['record' => $trip->tracking_no])->assertActionHidden('move')->assertActionHidden('cancel');
    Livewire::test(PlacesRelationManager::class, ['ownerRecord' => $load, 'pageClass' => ViewLoad::class])->assertOk();

    foreach ([staff('editor'), $trip->driver->user] as $user) {
        $this->actingAs($user);
        foreach ([...$read, ...$write] as $url) {
            $this->get($url)->assertForbidden();
        }
    }
});

it('writes a load in tons, checks it and announces it', function () {
    $admin = transportAdmin();
    $order = Order::factory()->create(['quantity_kg' => 1000000]);
    $site = Site::factory()->create();

    $form = Livewire::test(CreateLoad::class)->fillForm(['order_id' => $order->id])
        ->assertSchemaStateSet(['product_id' => $order->product_id, 'destination_site_id' => $order->destination_site_id, 'total_quantity_kg' => '1000', 'show_full_hours' => 48])
        ->fillForm([
            'loading_site_id' => $site->id, 'trucks_needed' => 5, 'planned_kg_per_truck' => '٣٤٫٥', 'pay_by' => 'trip', 'driver_fee' => 1250,
            'loading_from' => '2027-03-09', 'loading_to' => '2027-03-08',
        ])->call('create')->assertHasFormErrors(['loading_from', 'loading_to'])
        ->fillForm(['loading_from' => '2027-03-14', 'loading_to' => '2027-03-16', 'planned_kg_per_truck' => 'كثير'])->call('create')->assertHasFormErrors(['planned_kg_per_truck'])
        ->fillForm(['planned_kg_per_truck' => '34.5', 'destination_site_id' => null])->call('create')->assertHasFormErrors(['destination_site_id'])
        ->fillForm(['destination_site_id' => $order->destination_site_id])->call('create')->assertHasNoFormErrors();

    $load = Load::sole();
    $form->assertRedirect(LoadResource::getUrl('view', ['record' => $load]));
    expect($load->only('id', 'status', 'planned_kg_per_truck', 'total_quantity_kg', 'created_by', 'order_id'))
        ->toBe(['id' => $load->id, 'status' => LoadStatus::Draft, 'planned_kg_per_truck' => 34500, 'total_quantity_kg' => 1000000, 'created_by' => $admin->id, 'order_id' => $order->id])
        ->and($load->id)->toBeGreaterThan(100);

    Livewire::test(ViewLoad::class, ['record' => $load->id])
        ->assertDontSee('wa.me')
        ->callAction('publish')->assertNotified()
        ->assertSee("#load-{$load->id}")->assertActionVisible('share')->assertActionHidden('publish');
    expect($load->refresh()->status)->toBe(LoadStatus::Open);

    // Drivers have seen it: the cargo and the road stay as they are.
    Livewire::test(EditLoad::class, ['record' => $load->id])->assertFormFieldDisabled('product_id')->assertFormFieldDisabled('trucks_needed')
        ->fillForm(['driver_fee' => 1400, 'closes_at' => '2027-03-13 18:00'])->call('save')->assertHasNoFormErrors();
    expect($load->refresh()->only('driver_fee', 'trucks_needed', 'product_id'))->toBe(['driver_fee' => '1400.00', 'trucks_needed' => 5, 'product_id' => $order->product_id])
        // Typed in Baghdad's time.
        ->and($load->closes_at->format('Y-m-d H:i'))->toBe('2027-03-13 15:00');
});

it('saves only what was typed on a page that stood open', function () {
    transportAdmin();
    $order = Order::factory()->create();
    $load = Load::factory()->open(2)->create(['order_id' => $order->id, 'product_id' => $order->product_id, 'loading_from' => '2027-03-09', 'loading_to' => '2027-03-11']);
    $loadPage = Livewire::test(EditLoad::class, ['record' => $load->id])->fillForm(['note' => 'اتصل قبل الوصول']);
    $orderPage = Livewire::test(EditOrder::class, ['record' => $order->id])->fillForm(['notes' => 'ملاحظة']);

    // Meanwhile a colleague gives the load more days, and the first truck puts the order under way.
    app(RunLoad::class)->close($load);
    app(RunLoad::class)->reopen($load, '2027-03-16');
    app(AcceptLoad::class)($load, $driver = driverFor($load), asDriver($driver));

    $loadPage->call('save')->assertHasNoFormErrors();
    $orderPage->call('save')->assertHasNoFormErrors();
    expect($load->refresh()->only('note', 'trucks_taken'))->toBe(['note' => 'اتصل قبل الوصول', 'trucks_taken' => 1])
        ->and($load->loading_to->toDateString())->toBe('2027-03-16')
        ->and($order->refresh()->only('notes', 'status'))->toBe(['notes' => 'ملاحظة', 'status' => OrderStatus::InProgress]);
});

it('still saves a load and an order whose place or product was deleted since', function () {
    transportAdmin();
    $load = Load::factory()->open()->create();
    $order = Order::factory()->create();
    collect([$load->loadingSite, $load->destination, $order->product, $order->destination])->each->delete();
    $gone = $load->loadingSite->name;

    Livewire::test(EditLoad::class, ['record' => $load->id])->fillForm(['note' => 'بوابة 3'])->call('save')->assertHasNoFormErrors();
    Livewire::test(EditOrder::class, ['record' => $order->id])->fillForm(['notes' => 'اتصل أولاً'])->call('save')->assertHasNoFormErrors();
    expect($load->refresh()->note)->toBe('بوابة 3')->and($order->refresh()->notes)->toBe('اتصل أولاً');

    // Nobody can choose it anew.
    Livewire::test(CreateLoad::class)->assertFormFieldExists('loading_site_id', fn (Select $field): bool => ! str_contains(implode(' ', $field->getOptions()), $gone));
});

it('announces to chosen drivers only', function () {
    transportAdmin();
    $driver = Driver::factory()->complete(DriverStatus::Approved)->create();
    $load = Load::factory()->create();

    Livewire::test(EditLoad::class, ['record' => $load->id])
        ->fillForm(['audience' => 'chosen'])->call('save')->assertHasFormErrors(['chosenDrivers'])
        ->fillForm(['chosenDrivers' => [$driver->id]])->call('save')->assertHasNoFormErrors();
    expect($load->refresh()->chosenDrivers()->pluck('drivers.id')->all())->toBe([$driver->id]);
});

it('runs a load: adds a driver, changes the trucks, takes a place back, and closes', function () {
    transportAdmin();
    $load = Load::factory()->open(1)->create();
    [$first, $second, $busy] = [driverFor($load), driverFor($load), driverFor($load)];
    Shipment::factory()->driven(driver: $busy)->create();
    $page = Livewire::test(ViewLoad::class, ['record' => $load->id]);

    $page->callAction('add_driver', ['driver_id' => $busy->id])->assertNotified(__('refusals.staff.busy'));
    expect($load->refresh()->trucks_taken)->toBe(0);
    // The form is still open: another driver is chosen.
    $page->setActionData(['driver_id' => $first->id])->callMountedAction();
    expect($load->refresh()->only('trucks_taken', 'status'))->toBe(['trucks_taken' => 1, 'status' => LoadStatus::Filled]);
    $page->callAction('add_driver', ['driver_id' => $second->id])->assertNotified(__('refusals.staff.full'))->unmountAction();
    $page->callAction('set_trucks', ['trucks_needed' => 2]);
    expect($load->refresh()->only('status', 'trucks_needed', 'trucks_taken'))->toBe(['status' => LoadStatus::Open, 'trucks_needed' => 2, 'trucks_taken' => 1]);

    $place = $load->places()->sole();
    $places = Livewire::test(PlacesRelationManager::class, ['ownerRecord' => $load, 'pageClass' => ViewLoad::class])
        ->assertCanSeeTableRecords([$place])->assertSee($place->shipment->tracking_no);
    $places->callTableAction('no_show', $place);
    expect($place->refresh()->only('status', 'is_late'))->toBe(['status' => PlaceStatus::NoShow, 'is_late' => true]);
    $places->callTableAction('excuse', $place);
    expect($place->refresh()->is_late)->toBeFalse()->and(Activity::query()->where('event', 'excused')->count())->toBe(1);

    $page->callAction('add_driver', ['driver_id' => $second->id]);
    $places->callTableAction('remove', $load->places()->live()->sole(), ['reason' => 'تغيّر الموعد']);
    expect($load->refresh()->trucks_taken)->toBe(0)->and($load->places()->count())->toBe(2);

    $page->callAction('close');
    expect($load->refresh()->status)->toBe(LoadStatus::Closed);
    $page->callAction('reopen', ['loading_to' => '2027-03-01'])->assertHasFormErrors(['loading_to'])
        ->setActionData(['loading_to' => '2027-03-20'])->callMountedAction()->assertHasNoFormErrors();
    expect($load->refresh()->status)->toBe(LoadStatus::Open);

    $page->callAction('next_round', ['trucks_needed' => 3, 'loading_from' => '2027-04-01', 'loading_to' => '2027-04-02'])
        ->assertRedirect(LoadResource::getUrl('view', ['record' => $next = Load::query()->latest('id')->first()]));
    expect($next->only('status', 'trucks_needed'))->toBe(['status' => LoadStatus::Draft, 'trucks_needed' => 3]);

    $page->callAction('cancel', ['reason' => ''])->assertHasFormErrors(['reason'])->setActionData(['reason' => 'ألغى الزبون'])->callMountedAction();
    expect($load->refresh()->status)->toBe(LoadStatus::Cancelled);
});

it('tells the office when a load fills and when a driver gives up a place', function () {
    $admin = transportAdmin();
    $load = Load::factory()->open(1)->create();
    $driver = driverFor($load);
    $place = app(AcceptLoad::class)($load, $driver, asDriver($driver));
    $waiting = app(JoinWaitingList::class)($load, $other = driverFor($load), asDriver($other));

    expect($admin->notifications()->sole()->data['title'])->toBe("اكتمل عدد السيارات للنقلة {$load->id}");

    // Someone who only waited is no news; nor is what the office does itself.
    app(LeaveLoad::class)($waiting, asDriver($other));
    expect($admin->notifications()->count())->toBe(1);
    app(LeaveLoad::class)($place, asDriver($driver));
    expect($admin->notifications()->get()->pluck('data.title')->all())->toContain("{$driver->full_name} ألغى النقلة {$load->id}")->toHaveCount(2);
});

it('turns a won request into an order, with the customer\'s company and place', function () {
    transportAdmin();
    $product = Product::factory()->create();
    $quote = QuoteRequest::factory()->create(['product_id' => $product->id, 'quantity_mt' => 1200.5, 'company' => 'شركة تجريبية', 'phone_e164' => '+962790000001', 'country_iso3' => 'JOR', 'destination_port' => 'العقبة']);

    Livewire::test(ViewQuoteRequest::class, ['record' => $quote->id])
        ->mountAction('order')->assertSchemaStateSet(['merchant_id' => null, 'product_id' => $product->id, 'quantity_kg' => '1200.5'])
        ->callMountedAction()->assertHasNoFormErrors()
        ->assertRedirect(OrderResource::getUrl('view', ['record' => $order = Order::sole()]));

    expect($order->reference)->toMatch('/^OR-20270310-\d{4}$/')
        ->and($order->only('quantity_kg', 'status', 'quote_request_id'))->toBe(['quantity_kg' => 1200500, 'status' => OrderStatus::Confirmed, 'quote_request_id' => $quote->id])
        ->and($order->merchant->only('name', 'contact_phone_e164', 'status'))->toBe(['name' => 'شركة تجريبية', 'contact_phone_e164' => '+962790000001', 'status' => OrganizationStatus::Approved])
        ->and($order->destination->only('country_iso3', 'city'))->toBe(['country_iso3' => 'JOR', 'city' => 'العقبة'])
        ->and($quote->refresh()->only('status', 'organization_id'))->toBe(['status' => QuoteStatus::Won, 'organization_id' => $order->merchant_id]);
    Livewire::test(ViewQuoteRequest::class, ['record' => $quote->id])->assertActionHasUrl('order', OrderResource::getUrl('view', ['record' => $order]));

    // The next request from the same phone finds the company again.
    $again = QuoteRequest::factory()->create(['product_id' => $product->id, 'phone_e164' => '+962790000001']);
    Livewire::test(ViewQuoteRequest::class, ['record' => $again->id])->mountAction('order')->assertSchemaStateSet(['merchant_id' => $order->merchant_id]);
});

it('gives the owner of a company\'s phone that company when they sign in, and nobody else', function () {
    $company = Organization::factory()->create(['contact_phone_e164' => '+9647700000011']);
    $phone = fn (string $number): User => User::factory()->create(['email' => null, 'password' => null, 'phone_e164' => $number, 'phone_verified_at' => now()]);
    QuoteRequest::factory()->create(['phone_e164' => '+9647700000022', 'company' => 'أخرى'])->forceFill(['organization_id' => $company->id])->save();

    expect(MerchantAccount::claim($owner = $phone('+9647700000011'))?->id)->toBe($company->id)
        ->and($owner->organizations()->count())->toBe(1)
        ->and(MerchantAccount::claim($owner)?->id)->toBe($company->id)
        // A request linked to that company by the office does not open the company to its sender.
        ->and(MerchantAccount::claim($phone('+9647700000022')))->toBeNull()
        ->and(Organization::query()->count())->toBe(1);
});

it('shows an order with its loads and trucks, and announces from it', function () {
    transportAdmin();
    Livewire::test(CreateOrder::class)->fillForm([
        'merchant_id' => ($merchant = Organization::factory()->create())->id, 'product_id' => Product::factory()->create()->id, 'quantity_kg' => '250',
        'destination_site_id' => Site::factory()->create(['country_iso3' => 'JOR'])->id, 'contract_reference' => 'SO-20270310-JOR-000009-C', 'loading_site_id' => Site::factory()->create()->id,
    ])->call('create')->assertHasNoFormErrors();
    $order = Order::sole();
    expect($order->only('merchant_id', 'quantity_kg'))->toBe(['merchant_id' => $merchant->id, 'quantity_kg' => 250000]);

    $trip = Shipment::factory()->driven()->create(['order_id' => $order->id]);
    $load = Load::factory()->open()->create(['order_id' => $order->id]);
    Livewire::test(ViewOrder::class, ['record' => $order->id])->assertSee('250')->assertSee('34 طن')->assertSee('170 طن')->assertSee('46 طن')
        ->assertActionHasUrl('announce', LoadResource::getUrl('create', ['order' => $order->id]));
    Livewire::test(ShipmentsRelationManager::class, ['ownerRecord' => $order, 'pageClass' => ViewOrder::class])->assertCanSeeTableRecords([$trip])->assertSee($trip->tracking_no);
    Livewire::test(LoadsRelationManager::class, ['ownerRecord' => $order, 'pageClass' => ViewOrder::class])->assertCanSeeTableRecords([$load]);
    $this->get(LoadResource::getUrl('create', ['order' => $order->id]))->assertOk()->assertSee($order->reference);
    Livewire::withQueryParams(['order' => $order->id])->test(CreateLoad::class)->assertSchemaStateSet(['order_id' => $order->id, 'product_id' => $order->product_id, 'total_quantity_kg' => '250', 'show_full_hours' => 48]);
});

it('plans a truck, gives it to a driver, and moves it by hand', function () {
    transportAdmin();
    $driver = Driver::factory()->complete(DriverStatus::Approved)->create();
    $data = [
        'product_id' => Product::factory()->create()->id, 'planned_kg' => '34', 'loading_site_id' => Site::factory()->create()->id,
        'destination_site_id' => Site::factory()->create(['country_iso3' => 'JOR'])->id, 'planned_loading_on' => '2027-03-12',
    ];
    Livewire::test(CreateShipment::class)->fillForm($data)->call('create')->assertHasNoFormErrors();
    $trip = Shipment::sole();
    expect($trip->only('status', 'planned_kg', 'order_id'))->toBe(['status' => ShipmentStatus::Planned, 'planned_kg' => 34000, 'order_id' => null]);

    $page = Livewire::test(ViewShipment::class, ['record' => $trip->tracking_no])->assertActionHidden('move');
    $page->callAction('assign', ['driver_id' => $driver->id])->assertNotified();
    expect($trip->refresh()->only('status', 'driver_id'))->toBe(['status' => ShipmentStatus::Assigned, 'driver_id' => $driver->id]);

    // The same driver cannot be on a second one.
    Livewire::test(CreateShipment::class)->fillForm([...$data, 'driver_id' => $driver->id])->call('create')->assertNotified(__('refusals.staff.busy'));
    expect(Shipment::count())->toBe(1);

    $page->callAction('move', ['status' => 'at_loading', 'note' => 'اتصل السائق']);
    $page->callAction('note', ['note' => 'تأخير عند المنفذ'])->assertSee('تأخير عند المنفذ')->assertSee('اتصل السائق');
    expect($trip->refresh()->status)->toBe(ShipmentStatus::AtLoading)->and($trip->events()->count())->toBe(4);
    $page->callAction('cancel', ['reason' => 'عطل']);
    expect($trip->refresh()->status)->toBe(ShipmentStatus::Cancelled);
    $page->assertActionHidden('move')->assertActionHidden('cancel');
});

it('changes how long things wait', function () {
    transportAdmin();
    Livewire::test(ManageLogisticsSettings::class)->fillForm(['offer_minutes' => 2])->call('save')->assertHasFormErrors(['offer_minutes'])
        ->fillForm(['offer_minutes' => 45, 'late_cancel_hours' => 12, 'show_full_hours' => 24])->call('save')->assertHasNoFormErrors();

    expect(app(LogisticsSettings::class)->refresh()->toArray())->toMatchArray(['offer_minutes' => 45, 'late_cancel_hours' => 12, 'show_full_hours' => 24]);
    Livewire::test(CreateLoad::class)->assertSchemaStateSet(['show_full_hours' => 24]);
});

it('says that nothing was done when a colleague was faster', function () {
    transportAdmin();
    $load = Load::factory()->create();
    $page = Livewire::test(ViewLoad::class, ['record' => $load->id])->mountAction('publish');
    $load->forceFill(['status' => LoadStatus::Cancelled])->save();

    $page->callMountedAction()->assertNotified(__('admin.actions.stale'));
    expect($load->refresh()->status)->toBe(LoadStatus::Cancelled);

    // Not after a button that worked.
    Livewire::test(ViewLoad::class, ['record' => Load::factory()->create()->id])->callAction('publish')->assertNotNotified(__('admin.actions.stale'));
});
