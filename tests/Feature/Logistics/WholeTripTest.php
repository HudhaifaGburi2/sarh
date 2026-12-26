<?php

/*
 * One truck from the announcement to "closed", each party through its own door: our staff in the
 * admin, the driver through the API, the manufacturer, the broker and the merchant in their
 * accounts. The rules are tested one by one elsewhere; this one says that the parts fit together.
 */

use App\Enums\ClearanceStatus;
use App\Enums\OrganizationType;
use App\Enums\PaymentMethod;
use App\Enums\ShipmentStatus;
use App\Enums\SiteType;
use App\Enums\Source;
use App\Filament\Resources\CustomsClearances\Pages\ViewCustomsClearance;
use App\Filament\Resources\Loads\Pages\CreateLoad;
use App\Filament\Resources\Loads\Pages\ViewLoad;
use App\Filament\Resources\Shipments\Pages\ViewShipment;
use App\Livewire\Account\Clearance;
use App\Livewire\Account\Truck;
use App\Livewire\Account\Trucks;
use App\Loyalty\Points;
use App\Models\Load;
use App\Models\Order;
use App\Models\Organization;
use App\Models\Shipment;
use App\Models\ShipmentEvent;
use App\Models\Site;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

it('takes one truck from the announcement to closed', function () {
    $this->refreshApplicationWithLocale('ar');
    openPhoneLogin();
    fakePaperReader();
    Storage::fake('local');
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    // Days after today: an upload dated long ago would be cleaned away.
    $day = fn (int $days): string => today()->addDays($days)->toDateString();
    [$loading, $lastLoading, $atBorder, $arrival] = [$day(4), $day(6), $day(5), $day(6)];
    loyaltyProgram(change: ['early_access' => false]);

    [$merchant, $plant] = [Organization::factory()->create(['type' => OrganizationType::Merchant]), Organization::factory()->create(['type' => OrganizationType::Manufacturer])];
    $broker = broker();
    customsSettings(['broker_id' => $broker->id, 'usual_usd' => '4350.00']);
    $from = Site::factory()->create(['type' => SiteType::Manufacturer, 'organization_id' => $plant->id]);
    $to = Site::factory()->create(['type' => SiteType::Customer, 'country_iso3' => 'JOR', 'organization_id' => $merchant->id]);
    $border = Site::factory()->create(['type' => SiteType::Border]);
    $order = Order::factory()->create(['merchant_id' => $merchant->id, 'destination_site_id' => $to->id, 'quantity_kg' => 34000]);

    $office = staff('admin');
    $office->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
    [$atPlant, $atBroker, $atMerchant] = [asPartner($plant), asPartner($broker), asPartner($merchant)];
    $heard = fn (string $text): bool => str_contains($office->notifications()->get()->map(fn ($bell): string => $bell->data['title'].' '.($bell->data['body'] ?? ''))->implode("\n"), $text);

    // Our staff announce the load.
    $this->actingAs($office);
    Livewire::test(CreateLoad::class)->fillForm(['order_id' => $order->id])->fillForm([
        'loading_site_id' => $from->id, 'border_site_id' => $border->id, 'trucks_needed' => 1, 'planned_kg_per_truck' => '34', 'driver_rate' => '36.50',
        'loading_from' => $loading, 'loading_to' => $lastLoading,
    ])->call('create')->assertHasNoFormErrors();
    $load = Load::sole();
    $driver = driverFor($load);
    Livewire::test(ViewLoad::class, ['record' => $load->id])->callAction('publish')->assertNotified();

    // The driver hears of it and takes the place. The customs file opens by itself.
    $this->actingAs($driver->user);
    $this->getJson('/api/v1/me/news')->assertOk()->assertJsonPath('data.0.kind', 'new_load');
    $no = $this->postJson("/api/v1/loads/{$load->id}/place", [], ['Idempotency-Key' => 'take'])->assertOk()->json('data.tracking_no');
    $trip = Shipment::query()->firstWhere('tracking_no', $no);
    $clearance = $trip->clearances()->sole();
    expect($load->refresh()->trucks_taken)->toBe(1)->and($clearance->broker_id)->toBe($broker->id);

    // Our staff add a paper and ask for the driver's.
    $this->actingAs($office);
    Livewire::test(ViewCustomsClearance::class, ['record' => $clearance->id])
        ->callAction(TestAction::make('add')->schemaComponent('papers-section', 'infolist'), ['kind' => 'invoice', 'file' => pdf(), 'number' => 'INV-1'])->assertHasNoFormErrors()
        ->callAction('ask_driver')->assertNotified();
    $this->actingAs($driver->user)->getJson('/api/v1/me/news')->assertJsonPath('data.0.kind', 'customs_papers');
    $photo = fn (): UploadedFile => UploadedFile::fake()->image('photo.jpg', 900, 1200);
    $this->postJson('/api/v1/me/driver/documents/passport', ['file' => $photo()])->assertOk();

    // The driver reaches the plant, and the plant writes the certificate.
    $this->travelTo("{$loading} 08:00:00");
    $step = fn (string $to) => $this->actingAs($driver->user->refresh())->postJson("/api/v1/me/trips/{$no}/steps", ['step' => $to], ['Idempotency-Key' => $to])->assertOk()->assertJsonPath('data.status.value', $to);
    $step('at_loading');
    $this->actingAs($atPlant);
    Livewire::test(Trucks::class, ['company' => $plant])->assertSee($trip->refresh()->plate)->call('write', $no)
        ->set('form.number', 'B-77')->set('form.weight', '34')->set('form.seals', '5501 5502')->call('save')->assertHasNoErrors();
    expect($trip->refresh()->status)->toBe(ShipmentStatus::Loaded);

    // At the border before the papers are ready: the office hears of it. The broker clears the truck.
    $this->travelTo("{$atBorder} 08:00:00");
    $step('at_border')->assertJsonPath('data.customs.state', 'working');
    expect($heard($no))->toBeTrue();
    $this->actingAs($atBroker);
    $this->get(route('account.clearance', [$broker, $clearance->id]))->assertOk()->assertSee('5501')->assertSee('B-77')->assertDontSee('4,350');
    $desk = Livewire::test(Clearance::class, ['company' => $broker, 'clearance' => $clearance->id])->call('choose', 'submit')->set('declarationNo', 'D-9')->call('save')->assertHasNoErrors();
    $this->travelTo("{$atBorder} 14:00:00");
    $desk->call('choose', 'clear')->set('fee', '4150')->call('save')->assertHasNoErrors();
    expect($clearance->refresh()->status)->toBe(ClearanceStatus::Cleared)->and($trip->refresh()->status)->toBe(ShipmentStatus::CustomsCleared);

    // On to the customer, who confirms what came.
    $this->actingAs($driver->user)->getJson('/api/v1/me/trip')->assertJsonPath('data.customs.state', 'cleared');
    $step('in_transit');
    $this->travelTo("{$arrival} 10:00:00");
    $step('arrived');
    $this->postJson("/api/v1/me/trips/{$no}/papers/receipt", ['file' => $photo()], ['Idempotency-Key' => 'receipt'])->assertOk();
    expect($trip->refresh()->status)->toBe(ShipmentStatus::Delivered);
    $this->actingAs($atMerchant);
    $this->get(route('account.truck', [$merchant, $no]))->assertOk()->assertDontSee($driver->full_name)->assertDontSee($from->name)->assertDontSee('1,241');
    Livewire::test(Truck::class, ['company' => $merchant, 'tracking' => $no])->set('received', '33.95')->set('seals', '1')->call('confirm')->assertHasNoErrors();
    expect($trip->refresh()->received_kg)->toBe(33950)->and($heard('33.95'))->toBeTrue();

    // Our staff confirm the weight of the factory's scale, pay by it and close.
    $this->actingAs($office);
    Livewire::test(ViewShipment::class, ['record' => $no])
        ->callAction(TestAction::make('weigh_slip_confirm')->schemaComponent('weigh-slip-section', 'infolist'), ['net_kg' => '34000'])->assertHasNoFormErrors()
        ->callAction(TestAction::make('pay_pay')->schemaComponent('pay-section', 'infolist'), ['amount' => '1241', 'method' => PaymentMethod::Cash->value, 'paid_on' => $arrival])->assertHasNoFormErrors()
        ->callAction('move', ['status' => ShipmentStatus::Closed->value])->assertHasNoFormErrors();
    expect($trip->refresh()->status)->toBe(ShipmentStatus::Closed)->and($trip->driver_paid)->toBe('1241.00');

    // The driver has the money and the points, and we know what clearing saved.
    $news = collect($this->actingAs($driver->user)->getJson('/api/v1/me/news')->json('data'))->pluck('kind');
    expect($news)->toContain('customs_cleared', 'paid', 'points')
        ->and(Points::of($driver))->toBe(25)
        ->and($clearance->savedUsd())->toBe('200.00');

    // The history says who did each step, and through which door.
    $steps = $trip->events()->reorder('id')->get()->whereNotNull('to_status')->map(fn (ShipmentEvent $event): array => [$event->to_status, $event->source])->values()->all();
    expect($steps)->toBe([
        [ShipmentStatus::Assigned, Source::App], [ShipmentStatus::AtLoading, Source::App], [ShipmentStatus::Loaded, Source::Company], [ShipmentStatus::AtBorder, Source::App],
        [ShipmentStatus::CustomsCleared, Source::System], [ShipmentStatus::InTransit, Source::App], [ShipmentStatus::Arrived, Source::App], [ShipmentStatus::Delivered, Source::App], [ShipmentStatus::Closed, Source::Admin],
    ]);
});
