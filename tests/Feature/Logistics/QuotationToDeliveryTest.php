<?php

/*
 * From the client's request to the last truck: request › offer › contract › order › load › driver › factory › delivery,
 * and what must not come loose between them (ADR 0028). Every name and number here is invented.
 */

use App\Enums\LoadStatus;
use App\Enums\OrderStatus;
use App\Enums\OrganizationType;
use App\Enums\PlaceStatus;
use App\Enums\QuoteStatus;
use App\Enums\Refusal;
use App\Enums\ShipmentStatus;
use App\Enums\SiteType;
use App\Filament\Resources\Loads\Pages\CreateLoad;
use App\Filament\Resources\Loads\Pages\ViewLoad;
use App\Filament\Resources\Orders\Pages\CreateOrder;
use App\Filament\Resources\Orders\Pages\EditOrder;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Filament\Resources\QuoteRequests\Pages\ListQuoteRequests;
use App\Filament\Resources\QuoteRequests\Pages\QuoteBoard;
use App\Filament\Resources\QuoteRequests\Pages\ViewQuoteRequest;
use App\Filament\Resources\Shipments\Pages\CreateShipment;
use App\Filament\Resources\Shipments\Pages\ListShipments;
use App\Livewire\Account\Orders;
use App\Livewire\Account\Truck;
use App\Livewire\Account\Trucks;
use App\Loads\AcceptLoad;
use App\Loads\RunLoad;
use App\Models\Load;
use App\Models\Order;
use App\Models\Organization;
use App\Models\Product;
use App\Models\QuoteRequest;
use App\Models\Shipment;
use App\Models\Site;
use App\Models\User;
use App\Orders\ContractNumber;
use App\Orders\OrderFromQuote;
use App\Orders\RunOrder;
use App\Shipments\StartShipment;
use App\Support\Origin;
use App\Support\References;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

function ordersOffice(): User
{
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $user = staff('admin');
    $user->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
    test()->actingAs($user);

    return $user;
}

/** An order of 100 tons, and a load of it that drivers see. */
function orderWithLoad(int $trucks = 3, array $order = [], array $load = []): Load
{
    $order = Order::factory()->create(['quantity_kg' => 100000, ...$order]);

    return Load::factory()->open($trucks)->create(['order_id' => $order->id, 'product_id' => $order->product_id, 'destination_site_id' => $order->destination_site_id, ...$load]);
}

function takes(Load $load): Shipment
{
    return app(AcceptLoad::class)($load, $driver = driverFor($load), asDriver($driver))->shipment;
}

it('keeps one line from the client\'s chat to the last truck', function () {
    openWhatsAppBot();
    openPhoneLogin();
    fakePaperReader();
    Storage::fake('local');
    $grade = demoCatalogue();
    $phone = '66810000031';

    // The client, on WhatsApp: the request bears the number of the offer.
    foreach (['buy.quote', 'quote.family:bitumen', 'quote.grade:60_70'] as $button) {
        taps($button, $phone);
    }
    writes('68', $phone);
    taps('quote.packing:'.$grade->packingTypes()->first()->key, $phone);
    taps('quote.country:JOR', $phone);
    taps('quote.later', $phone);
    taps('quote.send', $phone);
    writes('Test Trading', $phone);
    writes('Test Buyer', $phone);
    $quote = QuoteRequest::query()->sole();
    $day = References::day(now());
    expect($quote->reference)->toBe("SO-{$day}-THA-000003-O");

    // Our staff send the offer; two weeks later it is a contract, and an order.
    $office = ordersOffice();
    Livewire::test(ViewQuoteRequest::class, ['record' => $quote->id])->callAction('status', ['status' => QuoteStatus::OfferSent->value])->assertHasNoFormErrors();
    $this->travel(14)->days();
    $contract = 'SO-'.References::day(now()).'-THA-000003-C';
    // A contract is made for one factory.
    $plant = Organization::factory()->create(['type' => OrganizationType::Manufacturer]);
    $from = Site::factory()->create(['type' => SiteType::Manufacturer, 'organization_id' => $plant->id]);
    Livewire::test(ViewQuoteRequest::class, ['record' => $quote->id])->mountAction('order')->assertSchemaStateSet(['contract_reference' => $contract, 'quantity_kg' => '68'])
        ->fillForm(['product_id' => $grade->id, 'loading_site_id' => $from->id])->callMountedAction()->assertHasNoFormErrors();
    $order = Order::query()->sole();
    expect($order->only('contract_reference', 'quote_request_id', 'quantity_kg'))->toBe(['contract_reference' => $contract, 'quote_request_id' => $quote->id, 'quantity_kg' => 68000])
        ->and($contract)->not->toContain($day)
        ->and($quote->refresh()->status)->toBe(QuoteStatus::Won);

    // The load for it, and two drivers who accept in the app.
    Livewire::withQueryParams(['order' => $order->id])->test(CreateLoad::class)->assertSchemaStateSet(['loading_site_id' => $from->id])->fillForm([
        'trucks_needed' => 2, 'planned_kg_per_truck' => '34', 'driver_fee' => 1250, 'loading_from' => $start = today()->addDays(3)->toDateString(), 'loading_to' => $start,
    ])->call('create')->assertHasNoFormErrors();
    $load = Load::query()->sole();
    Livewire::test(ViewLoad::class, ['record' => $load->id])->callAction('publish')->assertNotified();
    $trucks = collect([driverFor($load), driverFor($load)])->map(function ($driver) use ($load): Shipment {
        $this->actingAs($driver->user);
        $no = $this->postJson("/api/v1/loads/{$load->id}/place", [], ['Idempotency-Key' => "take-{$driver->id}"])->assertOk()->json('data.tracking_no');

        return Shipment::query()->where('tracking_no', $no)->sole();
    });
    expect($load->refresh()->status)->toBe(LoadStatus::Filled)->and($order->refresh()->status)->toBe(OrderStatus::InProgress)
        ->and($trucks->pluck('order_id')->unique()->all())->toBe([$order->id])->and($order->leftKg())->toBe(0);

    // The factory sees each truck with the client it loads for, and writes its بوجر; the driver goes on to the client.
    [$atPlant, $merchant] = [asPartner($plant), asPartner($order->merchant)];
    $this->travelTo("{$start} 08:00:00");
    foreach ($trucks as $i => $trip) {
        $step = fn (string $to) => $this->actingAs($trip->driver->user)->postJson("/api/v1/me/trips/{$trip->tracking_no}/steps", ['step' => $to], ['Idempotency-Key' => "{$to}-{$trip->id}"])->assertOk();
        $step('at_loading');
        $this->actingAs($atPlant);
        Livewire::test(Trucks::class, ['company' => $plant])->assertSee('Test Trading')->assertSee($trip->plate)->call('write', $trip->tracking_no)
            ->set('form.number', "B-{$i}")->set('form.weight', '34')->set('form.seals', "70{$i}")->call('save')->assertHasNoErrors();
        $this->travel(5)->hours();
        foreach (['at_border', 'in_transit', 'arrived'] as $to) {
            $step($to);
        }
        expect($office->notifications()->get()->pluck('data.title')->implode("\n"))->not->toContain("وصلت كمية الطلبية {$order->reference}");
        $this->postJson("/api/v1/me/trips/{$trip->tracking_no}/papers/receipt", ['file' => UploadedFile::fake()->image('r.jpg', 900, 1200)], ['Idempotency-Key' => "receipt-{$trip->id}"])->assertOk();
        $this->actingAs($merchant);
        Livewire::test(Truck::class, ['company' => $order->merchant, 'tracking' => $trip->tracking_no])->set('received', '33.98')->set('seals', '1')->call('confirm')->assertHasNoErrors();
    }

    // The client finds the contract over the trucks, the office hears that all has come, and completes the order.
    Livewire::test(Orders::class, ['company' => $order->merchant])->assertSee($contract)->assertSee($trucks[0]->tracking_no)->assertSee($trucks[1]->tracking_no);
    expect($office->notifications()->get()->pluck('data.title')->filter(fn (string $title): bool => str_contains($title, "وصلت كمية الطلبية {$order->reference}")))->toHaveCount(1);
    ordersOffice();
    Livewire::test(ViewOrder::class, ['record' => $order->id])->callAction('complete')->assertNotified();
    expect($order->refresh()->status)->toBe(OrderStatus::Completed);

    // From the number of the contract to every truck.
    Livewire::test(ListShipments::class)->searchTable($contract)->assertCanSeeTableRecords($trucks);
    Livewire::test(ListOrders::class)->searchTable($contract)->assertCanSeeTableRecords([$order]);
});

it('takes the number of a contract only when it fits the offer and the client', function () {
    ordersOffice();
    $merchant = Organization::factory()->create(['contact_phone_e164' => '+962790000001']);
    $first = Order::factory()->create(['merchant_id' => $merchant->id, 'contract_reference' => 'SO-20270105-JOR-000005-C']);
    $other = QuoteRequest::factory()->create(['reference' => 'SO-20270101-JOR-000007-O', 'phone_e164' => '+962790000007']);
    $quote = QuoteRequest::factory()->create(['reference' => 'SO-20270101-JOR-000006-O']);
    $problem = fn (string $number, ?int $company = null, ?QuoteRequest $of = null): ?string => ContractNumber::problem($number, $company ?? $merchant->id, $of);

    foreach (['C-1', 'SO-20270105-KSA-000001-C', 'SO-20271305-JOR-000008-C', 'SO-20270105-JOR-00008-C', 'SO-20270105-JOR-000008-O', 'SO-20270105-JOR-000008'] as $wrong) {
        expect($problem($wrong))->toBe(__('loads.errors.contract'), $wrong);
    }

    // The offer's own serial, whatever the day.
    expect($problem('SO-20270109-JOR-000006-C', of: $quote))->toBeNull()
        ->and($problem('SO-20270109-JOR-000009-C', of: $quote))->toBe(__('loads.errors.contract_offer', ['offer' => $quote->reference, 'deal' => 'JOR-000006']))
        // More orders of one contract are fine for the same client, with the same number.
        ->and($problem('so-٢٠٢٧٠١٠٥-jor-000005-c '))->toBeNull()
        ->and($problem('SO-20270105-JOR-000005-C-R1'))->toBeNull()
        ->and($problem('SO-20270106-JOR-000005-C'))->toBe(__('loads.errors.contract_same', ['order' => $first->reference, 'number' => $first->contract_reference]))
        ->and($problem('SO-20270105-JOR-000005-C', Organization::factory()->create()->id))->toBe(__('loads.errors.contract_other', ['order' => $first->reference, 'merchant' => $merchant->name]))
        ->and($problem('SO-20270105-JOR-000007-C'))->toBe(__('loads.errors.contract_request', ['offer' => $other->reference, 'merchant' => $other->company]))
        // The serials of another country are its own.
        ->and($problem('SO-20270105-THA-000005-C'))->toBeNull()
        ->and($problem(''))->toBeNull();

    // In the form it is written as we write it.
    $form = Livewire::test(CreateOrder::class)->fillForm([
        'merchant_id' => $merchant->id, 'product_id' => Product::factory()->create()->id, 'quantity_kg' => '50', 'destination_site_id' => $first->destination_site_id, 'contract_reference' => 'C-1',
    ])->call('create')->assertHasFormErrors(['contract_reference']);
    $form->fillForm(['contract_reference' => 'so-20270105-jor-000005-c', 'loading_site_id' => Site::factory()->create()->id])->call('create')->assertHasNoFormErrors();
    expect(Order::query()->latest('id')->first()->contract_reference)->toBe('SO-20270105-JOR-000005-C');
});

it('leaves an old order with another kind of number as it is', function () {
    ordersOffice();
    $order = Order::factory()->create(['contract_reference' => 'C-1']);
    Livewire::test(EditOrder::class, ['record' => $order->id])->fillForm(['notes' => 'ملاحظة'])->call('save')->assertHasNoFormErrors();
    expect($order->refresh()->only('contract_reference', 'notes'))->toBe(['contract_reference' => 'C-1', 'notes' => 'ملاحظة']);
});

it('does not give a new offer the serial of a contract written by hand', function () {
    Order::factory()->create(['contract_reference' => 'SO-20270105-JOR-000012-C-R1']);
    expect(ContractNumber::lastSerial('JOR'))->toBe(12)->and(ContractNumber::lastSerial('THA'))->toBe(0);
    openWhatsAppBot();
    $grade = demoCatalogue();
    foreach (['buy.quote', 'quote.family:bitumen', 'quote.grade:60_70'] as $button) {
        taps($button, '962790000031');
    }
    writes('500', '962790000031');
    taps('quote.packing:'.$grade->packingTypes()->first()->key, '962790000031');
    taps('quote.country:JOR', '962790000031');
    taps('quote.later', '962790000031');
    taps('quote.send', '962790000031');
    writes('Test Trading', '962790000031');
    writes('Test Buyer', '962790000031');
    expect(QuoteRequest::query()->sole()->reference)->toEndWith('-JOR-000013-O');
});

it('makes one order of a request, at the place the client has already', function () {
    $product = Product::factory()->create();
    $make = fn (QuoteRequest $quote): Order => app(OrderFromQuote::class)($quote, ['merchant_id' => OrderFromQuote::knownMerchant($quote)?->id, 'product_id' => $product->id, 'quantity_kg' => 1000]);
    $quote = QuoteRequest::factory()->create(['phone_e164' => '+962790000001', 'country_iso3' => 'JOR', 'destination_port' => 'العقبة']);
    $order = $make($quote);
    expect(refusal(fn () => $make($quote)))->toBe(Refusal::HasOrder)->and(Order::query()->count())->toBe(1);

    $next = $make(QuoteRequest::factory()->create(['phone_e164' => '+962790000001', 'country_iso3' => 'JOR', 'destination_port' => 'العقبة']));
    expect($next->merchant_id)->toBe($order->merchant_id)->and($next->destination_site_id)->toBe($order->destination_site_id);
});

it('keeps a request won while its order goes on', function () {
    ordersOffice();
    $quote = QuoteRequest::factory()->status(QuoteStatus::Won)->create();
    $order = Order::factory()->create(['quote_request_id' => $quote->id]);
    $free = QuoteRequest::factory()->create();
    $no = __('refusals.has_order', ['order' => $order->reference]);

    Livewire::test(QuoteBoard::class)->call('move', $quote->id, 'lost')->assertNotified($no);
    Livewire::test(ViewQuoteRequest::class, ['record' => $quote->id])->callAction('status', ['status' => QuoteStatus::New->value])->assertNotified($no);
    Livewire::test(ListQuoteRequests::class)->callTableBulkAction('status', [$quote, $free], ['status' => QuoteStatus::Lost->value])->assertNotified("{$quote->reference}: {$no}");
    expect($quote->refresh()->status)->toBe(QuoteStatus::Won)->and($free->refresh()->status)->toBe(QuoteStatus::Lost);

    app(RunOrder::class)->cancel($order, Origin::staff(staff()), 'تراجع الزبون');
    Livewire::test(QuoteBoard::class)->call('move', $quote->id, 'lost');
    expect($quote->refresh()->status)->toBe(QuoteStatus::Lost);
});

it('stops what has not been loaded when an order is cancelled', function () {
    ordersOffice();
    $load = orderWithLoad(4);
    [$waiting, $loaded] = [takes($load), takes($load)];
    giveCertificate($loaded);
    $draft = Load::factory()->create(['order_id' => $load->order_id, 'product_id' => $load->product_id]);
    $closed = orderWithLoad(1, load: ['order_id' => $load->order_id]);
    $done = takes($closed);
    $done->update(['status' => ShipmentStatus::Delivered]);
    app(RunLoad::class)->close($closed);
    $byHand = app(StartShipment::class)->plan(['order_id' => $load->order_id, 'planned_kg' => 34000, ...$load->only('product_id', 'loading_site_id', 'destination_site_id')], null, Origin::staff(staff()));
    $elsewhere = orderWithLoad();
    $untouched = takes($elsewhere);

    Livewire::test(ViewOrder::class, ['record' => $load->order_id])->callAction('cancel', ['reason' => ''])->assertHasFormErrors(['reason' => 'required'])
        ->setActionData(['reason' => 'ألغى الزبون العقد'])->callMountedAction()->assertHasNoFormErrors();

    expect($load->order->refresh()->status)->toBe(OrderStatus::Cancelled)
        ->and($load->refresh()->status)->toBe(LoadStatus::Cancelled)->and($draft->refresh()->status)->toBe(LoadStatus::Cancelled)
        ->and($closed->refresh()->status)->toBe(LoadStatus::Closed)
        ->and($waiting->refresh()->status)->toBe(ShipmentStatus::Cancelled)->and($byHand->refresh()->status)->toBe(ShipmentStatus::Cancelled)
        ->and($waiting->place->only('status', 'reason'))->toBe(['status' => PlaceStatus::Removed, 'reason' => 'ألغى الزبون العقد'])
        ->and($loaded->refresh()->status)->toBe(ShipmentStatus::Loaded)->and($done->refresh()->status)->toBe(ShipmentStatus::Delivered)
        ->and($elsewhere->refresh()->status)->toBe(LoadStatus::Open)->and($untouched->refresh()->status)->toBe(ShipmentStatus::Assigned);
});

it('sends no truck for an order that is over or not agreed yet', function (OrderStatus $status) {
    ordersOffice();
    $load = orderWithLoad();
    $draft = Load::factory()->create(['order_id' => $load->order_id, 'product_id' => $load->product_id]);
    $load->order->update(['status' => $status]);
    $by = Origin::staff(staff());
    $driver = driverFor($load);

    expect(refusal(fn () => app(AcceptLoad::class)($load, $driver, asDriver($driver))))->toBe(Refusal::OrderClosed)
        ->and(refusal(fn () => app(RunLoad::class)->publish($draft)))->toBe(Refusal::OrderClosed)
        ->and(refusal(fn () => app(RunLoad::class)->setTrucks($load, 9)))->toBe(Refusal::OrderClosed)
        ->and(refusal(fn () => app(RunLoad::class)->setTrucks($load, 1)))->toBeNull()
        ->and(refusal(fn () => app(RunLoad::class)->nextRound($load, [], $by)))->toBe(Refusal::OrderClosed)
        ->and(refusal(fn () => app(StartShipment::class)->plan(['order_id' => $load->order_id, 'planned_kg' => 1, ...$load->only('product_id', 'loading_site_id', 'destination_site_id')], null, $by)))->toBe(Refusal::OrderClosed);
    app(RunLoad::class)->close($load);
    expect(refusal(fn () => app(RunLoad::class)->reopen($load)))->toBe(Refusal::OrderClosed)->and(Shipment::query()->count())->toBe(0);

    Livewire::test(ViewOrder::class, ['record' => $load->order_id])->assertActionHidden('announce');
    Livewire::test(CreateLoad::class)->fillForm(['order_id' => $load->order_id])->call('create')->assertHasFormErrors(['order_id']);
    Livewire::test(CreateShipment::class)->fillForm(['order_id' => $load->order_id])->call('create')->assertHasFormErrors(['order_id']);
})->with([OrderStatus::Requested, OrderStatus::Completed, OrderStatus::Cancelled]);

it('completes an order only when no truck of it is on its way', function () {
    ordersOffice();
    $load = orderWithLoad(3);
    $trip = takes($load);
    $draft = Load::factory()->create(['order_id' => $load->order_id, 'product_id' => $load->product_id]);
    $page = Livewire::test(ViewOrder::class, ['record' => $load->order_id])->callAction('complete')->assertNotified(__('refusals.order_moving', ['count' => 1]));
    expect($load->order->refresh()->status)->toBe(OrderStatus::InProgress);

    $trip->update(['status' => ShipmentStatus::Delivered]);
    $page->callMountedAction();
    expect($load->order->refresh()->status)->toBe(OrderStatus::Completed)->and($load->refresh()->status)->toBe(LoadStatus::Closed)->and($draft->refresh()->status)->toBe(LoadStatus::Cancelled);

    // The client wants more after all.
    Livewire::test(ViewOrder::class, ['record' => $load->order_id])->assertActionHidden('complete')->assertActionHidden('cancel')->callAction('reopen');
    expect($load->order->refresh()->status)->toBe(OrderStatus::InProgress);

    $asked = Order::factory()->create(['status' => OrderStatus::Requested]);
    Livewire::test(ViewOrder::class, ['record' => $asked->id])->callAction('confirm')->assertActionVisible('announce');
    expect($asked->refresh()->status)->toBe(OrderStatus::Confirmed);
});

it('counts what was loaded, what is announced and what is left', function () {
    $load = orderWithLoad(2);
    $order = fn (): Order => $load->order()->first();
    expect($order()->announcedKg())->toBe(68000)->and($order()->leftKg())->toBe(32000);

    $trip = takes($load);
    expect($order()->arrangedKg())->toBe(34000)->and($order()->announcedKg())->toBe(34000)->and($order()->leftKg())->toBe(32000);
    // The truck took less than planned: the rest is still to be sent.
    giveCertificate($trip, ['netKg' => 30000]);
    expect($order()->arrangedKg())->toBe(30000)->and($order()->leftKg())->toBe(36000)
        ->and($order()->trucksTooMany(34000, 34000))->toBe(0)
        // The last truck is seldom full: that is no truck too many.
        ->and($order()->trucksTooMany(68000, 34000))->toBe(0)
        ->and($order()->trucksTooMany(102000, 34000))->toBe(1);
});

it('warns when more trucks are asked for than the order needs, and lets staff decide', function () {
    ordersOffice();
    $order = Order::factory()->create(['quantity_kg' => 100000]);
    $warning = trans_choice('loads.hints.too_many', 2, ['count' => 2, 'left' => '100 طن', 'total' => '100 طن']);
    Livewire::test(CreateLoad::class)->fillForm(['order_id' => $order->id, 'trucks_needed' => 3, 'planned_kg_per_truck' => '34'])->assertDontSee('عن الحاجة')
        ->fillForm(['trucks_needed' => 5])->assertSee($warning)
        ->fillForm(['loading_site_id' => Site::factory()->create()->id, 'loading_from' => today()->addDay()->toDateString(), 'loading_to' => today()->addDay()->toDateString()])->call('create')->assertHasNoFormErrors();
    $load = Load::query()->sole();
    Livewire::test(ViewLoad::class, ['record' => $load->id])->mountAction('publish')->assertMountedActionModalSee($warning)->callMountedAction();
    expect($load->refresh()->status)->toBe(LoadStatus::Open);
    Livewire::test(ViewOrder::class, ['record' => $order->id])->assertSee(__('loads.fields.too_much'))->assertSee('70 طن');
    Livewire::test(ViewLoad::class, ['record' => $load->id])->callAction('set_trucks', ['trucks_needed' => 6])->assertNotified(trans_choice('loads.hints.too_many', 3, ['count' => 3, 'left' => '100 طن', 'total' => '100 طن']));
});

it('keeps the client and the product of an order that has trucks', function () {
    ordersOffice();
    $load = orderWithLoad();
    Livewire::test(EditOrder::class, ['record' => $load->order_id])->assertFormFieldDisabled('merchant_id')->assertFormFieldDisabled('product_id')
        ->fillForm(['quantity_kg' => '120'])->call('save')->assertHasNoFormErrors();
    expect($load->order->refresh()->quantity_kg)->toBe(120000);
    Livewire::test(EditOrder::class, ['record' => Order::factory()->create()->id])->assertFormFieldEnabled('merchant_id');

    // And a truck for it carries that product.
    $data = ['order_id' => $load->order_id, 'product_id' => Product::factory()->create()->id];
    Livewire::test(CreateLoad::class)->fillForm(['order_id' => $load->order_id])->fillForm($data)->call('create')->assertHasFormErrors(['product_id']);
    Livewire::test(CreateShipment::class)->fillForm(['order_id' => $load->order_id])->fillForm($data)->call('create')->assertHasFormErrors(['product_id']);
});
