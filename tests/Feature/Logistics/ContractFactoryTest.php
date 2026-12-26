<?php

/* A contract is made for one factory: every order, load and truck under it is loaded there (ADR 0029). */

use App\Enums\LoadStatus;
use App\Enums\OrderStatus;
use App\Enums\OrganizationType;
use App\Enums\QuoteStatus;
use App\Enums\Refusal;
use App\Enums\ShipmentStatus;
use App\Filament\Resources\Loads\Pages\CreateLoad;
use App\Filament\Resources\Orders\Pages\CreateOrder;
use App\Filament\Resources\Orders\Pages\EditOrder;
use App\Filament\Resources\Shipments\Pages\CreateShipment;
use App\Livewire\Account\Groups;
use App\Loads\RunLoad;
use App\Models\Load;
use App\Models\Order;
use App\Models\Organization;
use App\Models\Product;
use App\Models\QuoteRequest;
use App\Models\Shipment;
use App\Models\Site;
use App\Orders\ContractFactory;
use App\Orders\OrderFromQuote;
use App\Shipments\StartShipment;
use App\Support\Origin;
use Filament\Facades\Filament;
use Livewire\Livewire;

const CONTRACT = 'SO-20270110-JOR-000003-C';

beforeEach(function () {
    $this->refreshApplicationWithLocale('ar');
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->travelTo('2027-03-10 09:00:00');
    $this->user = staff('admin');
    $this->user->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
    $this->actingAs($this->user);
    $this->merchant = Organization::factory()->create(['name' => 'تاجر تجريبي']);
    [$this->here, $this->elsewhere] = [Site::factory()->create(['name' => 'معمل أول تجريبي']), Site::factory()->create(['name' => 'معمل ثانٍ تجريبي'])];
    $this->order = fn (array $with = []): Order => Order::factory()->create(['merchant_id' => $this->merchant->id, 'contract_reference' => CONTRACT, 'loading_site_id' => $this->here->id, ...$with]);
    $this->truck = fn (Order $order, Site $site): Shipment => app(StartShipment::class)->plan([
        ...$order->only(['product_id', 'destination_site_id']), 'order_id' => $order->id, 'loading_site_id' => $site->id, 'planned_kg' => 34000, 'planned_loading_on' => now()->addDay(),
    ], null, Origin::staff($this->user));
});

it('sends no truck of an order to another factory', function () {
    $order = ($this->order)();

    expect(refusal(fn () => ($this->truck)($order, $this->elsewhere)))->toBe(Refusal::OtherFactory)->and(Shipment::count())->toBe(0)
        ->and(($this->truck)($order, $this->here)->loading_site_id)->toBe($this->here->id);
});

it('announces no load of an order at another factory', function () {
    $order = ($this->order)();
    $load = fn (Site $site): Load => Load::factory()->create(['order_id' => $order->id, 'product_id' => $order->product_id, 'loading_site_id' => $site->id]);

    expect(refusal(fn () => app(RunLoad::class)->publish($load($this->elsewhere))))->toBe(Refusal::OtherFactory)
        ->and(app(RunLoad::class)->publish($load($this->here))->status)->toBe(LoadStatus::Open);
});

it('gives an order without a factory that of its first load or truck, for good', function () {
    $order = ($this->order)(['contract_reference' => null, 'loading_site_id' => null]);
    ($this->truck)($order, $this->elsewhere);

    expect($order->refresh()->loading_site_id)->toBe($this->elsewhere->id)->and(refusal(fn () => ($this->truck)($order, $this->here)))->toBe(Refusal::OtherFactory);
});

it('knows the factory of a contract from its other orders, but not from another contract', function () {
    ($this->order)();
    $second = ($this->order)(['loading_site_id' => null]);
    $other = ($this->order)(['contract_reference' => 'SO-20270110-JOR-000004-C', 'loading_site_id' => null]);

    expect(ContractFactory::of($second)?->id)->toBe($this->here->id)->and(refusal(fn () => ($this->truck)($second, $this->elsewhere)))->toBe(Refusal::OtherFactory)
        ->and(ContractFactory::of($other))->toBeNull();
});

it('asks for the factory of a contract, and holds a second order to it', function () {
    $first = ($this->order)();
    ($this->truck)($first, $this->here);
    $form = ['merchant_id' => $this->merchant->id, 'product_id' => $first->product_id, 'quantity_kg' => '500', 'destination_site_id' => $first->destination_site_id];
    $page = fn (array $with) => Livewire::test(CreateOrder::class)->fillForm([...$form, ...$with])->call('create');

    $page(['contract_reference' => 'SO-20270110-JOR-000009-C'])->assertHasFormErrors(['loading_site_id' => 'required']);
    $page(['contract_reference' => CONTRACT, 'loading_site_id' => $this->elsewhere->id])->assertHasFormErrors(['loading_site_id'])->assertSee($first->reference);
    $page(['contract_reference' => CONTRACT, 'loading_site_id' => $this->here->id])->assertHasNoFormErrors();
    // Nothing is agreed yet: no contract, no factory.
    $page([])->assertHasNoFormErrors();
    expect(Order::query()->orderBy('id')->pluck('loading_site_id')->all())->toBe([$this->here->id, $this->here->id, null]);
});

it('fills in the factory when the number of a known contract is typed', function () {
    ($this->order)();

    Livewire::test(CreateOrder::class)->set('data.contract_reference', 'so-20270110-jor-000003-c')->assertSchemaStateSet(['loading_site_id' => $this->here->id]);
});

it('moves the whole contract to another factory while nothing has gone out, and never after', function () {
    [$first, $second] = [($this->order)(), ($this->order)()];
    Livewire::test(EditOrder::class, ['record' => $first->id])->fillForm(['loading_site_id' => $this->elsewhere->id])->call('save')->assertHasNoFormErrors();
    expect($second->refresh()->loading_site_id)->toBe($this->elsewhere->id);

    // One truck fixes it for both orders.
    ($this->truck)($second, $this->elsewhere);
    Livewire::test(EditOrder::class, ['record' => $first->id])->assertFormFieldDisabled('loading_site_id');
    Livewire::test(EditOrder::class, ['record' => $second->id])->assertFormFieldDisabled('loading_site_id');
});

it('puts no order with trucks under the contract of another factory', function () {
    ($this->truck)(($this->order)(), $this->here);
    $other = ($this->order)(['contract_reference' => null, 'loading_site_id' => $this->elsewhere->id]);
    ($this->truck)($other, $this->elsewhere);

    Livewire::test(EditOrder::class, ['record' => $other->id])->fillForm(['contract_reference' => CONTRACT])->call('save')->assertHasFormErrors(['contract_reference']);
    expect($other->refresh()->contract_reference)->toBeNull();
});

it('forgets the factory of a cancelled order', function () {
    ($this->order)(['status' => OrderStatus::Cancelled]);

    expect(ContractFactory::ofContract(CONTRACT))->toBeNull();
});

it('takes the factory of the order into the forms of a load and a shipment', function (string $page, string $quantity) {
    $order = ($this->order)();

    Livewire::test($page)->set('data.order_id', $order->id)->assertSchemaStateSet(['loading_site_id' => $this->here->id])
        ->fillForm(['loading_site_id' => $this->elsewhere->id, $quantity => '34'])->call('create')->assertHasFormErrors(['loading_site_id'])->assertSee('معمل أول تجريبي');
})->with([[CreateLoad::class, 'planned_kg_per_truck'], [CreateShipment::class, 'planned_kg']]);

it('makes the order of an offer with the factory of its contract', function () {
    $quote = QuoteRequest::factory()->create(['reference' => 'SO-20270105-JOR-000003-O', 'status' => QuoteStatus::New]);
    $order = app(OrderFromQuote::class)($quote, ['product_id' => Product::factory()->create()->id, 'quantity_kg' => 150000, 'contract_reference' => CONTRACT, 'loading_site_id' => $this->here->id]);

    expect($order->loading_site_id)->toBe($this->here->id);
});

it('shows a factory an order of its contract before any driver accepted', function () {
    openPhoneLogin();
    $factory = Organization::factory()->create(['type' => OrganizationType::Manufacturer]);
    $this->here->update(['organization_id' => $factory->id]);
    $order = ($this->order)();
    $gone = ($this->order)(['status' => OrderStatus::Completed]);
    $theirs = ($this->order)(['contract_reference' => null, 'loading_site_id' => $this->elsewhere->id]);
    asPartner($factory);

    Livewire::test(Groups::class, ['company' => $factory])->assertSee($order->reference)->assertSee('تاجر تجريبي')->assertSee(__('partners.groups.waiting'))
        ->assertDontSee($gone->reference)->assertDontSee($theirs->reference)
        ->call('download', $order->id)->assertNoFileDownloaded();
});

it('gives orders from before the place of their first truck', function () {
    $order = ($this->order)(['loading_site_id' => null]);
    Shipment::factory()->create(['order_id' => $order->id, 'loading_site_id' => $this->elsewhere->id, 'status' => ShipmentStatus::Cancelled]);
    Shipment::factory()->create(['order_id' => $order->id, 'loading_site_id' => $this->here->id]);
    $migration = require database_path('migrations/2027_01_09_100100_link_each_contract_to_one_factory.php');
    $migration->down();
    $migration->up();

    expect($order->refresh()->loading_site_id)->toBe($this->here->id);
});
