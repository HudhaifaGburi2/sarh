<?php

use App\Drivers\Reading\PaperNotRead;
use App\Enums\DriverStatus;
use App\Enums\PaperState;
use App\Enums\Refusal;
use App\Enums\ShipmentEventType;
use App\Enums\ShipmentPaperKind;
use App\Enums\ShipmentStatus;
use App\Enums\SlipProblem;
use App\Events\ShipmentPaperRead;
use App\Events\WeighSlipNeedsReview;
use App\Filament\Resources\Shipments\Pages\ListShipments;
use App\Filament\Resources\Shipments\Pages\ViewShipment;
use App\Models\Driver;
use App\Models\Shipment;
use App\Models\ShipmentPaper;
use App\Models\Site;
use App\Models\User;
use App\Models\WeighSlip;
use App\Shipments\MoveShipment;
use App\Shipments\Papers\SendPaper;
use App\Shipments\Papers\TripPapers;
use App\Support\Origin;
use App\WeighSlips\RecordWeighSlip;
use App\WeighSlips\SlipChecks;
use App\WeighSlips\SlipFacts;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
 * القبان, the slip of the factory's scale (ADR 0019). Every value here is invented.
 */

beforeEach(function (): void {
    Storage::fake(ShipmentPaper::DISK);
    $this->travelTo('2027-03-10 09:00:00');
    $this->reader = fakePaperReader();
});

function weighedTrip(ShipmentStatus $status = ShipmentStatus::AtLoading, array $data = []): Shipment
{
    $driver = Driver::factory()->complete(DriverStatus::Approved)->create(['full_name' => 'سائق تجريبي أول المثال', 'reading_consent_at' => now()]);

    return Shipment::factory()->driven($status, $driver)->create(['planned_kg' => 34000, ...$data])->load('driver.user');
}

function sendSlip(Shipment $trip, ?Origin $by = null): ShipmentPaper
{
    return app(SendPaper::class)($trip, ShipmentPaperKind::WeighSlip, UploadedFile::fake()->image('slip.jpg', 900, 1200), $by ?? asDriver($trip->driver));
}

function weigh(Shipment $trip, array $change = [], ?Origin $by = null): WeighSlip
{
    return app(RecordWeighSlip::class)->confirm($trip, new SlipFacts(...['number' => '4102', 'emptyKg' => 15200, 'totalKg' => 49150, 'netKg' => 33950, ...$change]), $by ?? Origin::staff(User::factory()->create()));
}

/** @return list<string> */
function slipProblems(Shipment $trip): array
{
    $trip = $trip->fresh();

    return array_column(app(SlipChecks::class)->problems($trip, $trip->weighSlip), 'value');
}

function onSlip(string $action): TestAction
{
    return TestAction::make("weigh_slip_{$action}")->schemaComponent('weigh-slip-section', 'infolist');
}

it('keeps what the photo says until a person confirms it, and the trip waits for neither', function () {
    Event::fake([WeighSlipNeedsReview::class, ShipmentPaperRead::class]);
    $trip = weighedTrip();
    expect(TripPapers::weighSlip($trip))->toBe(PaperState::Wanted);
    sendSlip($trip);
    $trip->refresh();

    expect($trip->weighSlip->only('slip_no', 'empty_kg', 'total_kg', 'net_kg', 'confirmed_at'))
        ->toBe(['slip_no' => '4102', 'empty_kg' => 15200, 'total_kg' => 49150, 'net_kg' => 33950, 'confirmed_at' => null])
        ->and($trip->loadedKg())->toBeNull()->and($trip->status)->toBe(ShipmentStatus::AtLoading)
        ->and(TripPapers::weighSlip($trip))->toBe(PaperState::Sent)->and(slipProblems($trip))->toBe([]);
    Event::assertDispatched(WeighSlipNeedsReview::class);
    // The bot answers that event with words about the certificate.
    Event::assertNotDispatched(ShipmentPaperRead::class);

    weigh($trip);
    expect($trip->refresh()->loadedKg())->toBe(33950)->and(TripPapers::weighSlip($trip))->toBe(PaperState::Confirmed)
        ->and($trip->events()->where('type', ShipmentEventType::WeighSlip)->sole()->note)->toContain('33,950');
});

it('counts the scale before the certificate, and the shortage from it', function () {
    $trip = weighedTrip();
    giveCertificate($trip, ['netKg' => 34000]);
    expect($trip->refresh()->loadedKg())->toBe(34000);
    weigh($trip);
    $trip->refresh()->forceFill(['received_kg' => 33900]);

    expect($trip->loadedKg())->toBe(33950)->and($trip->shortageKg())->toBe(50)
        ->and(slipProblems($trip))->toBe(['certificate_differs']);
});

it('refuses weights that cannot be right', function (array $change) {
    $trip = weighedTrip();
    expect(refusal(fn () => weigh($trip, $change)))->toBe(Refusal::SlipBlocked)->and(WeighSlip::query()->count())->toBe(0);
})->with(['no net weight' => [['netKg' => null]], 'a wrong sum' => [['netKg' => 33590]]]);

it('takes a slip with the net weight alone', function () {
    expect(weigh(weighedTrip(), ['emptyKg' => null, 'totalKg' => null])->net_kg)->toBe(33950);
});

it('shows what does not fit', function (array $change, array $problems) {
    $trip = weighedTrip();
    $this->reader->change = $change;
    sendSlip($trip);

    expect(slipProblems($trip))->toBe($problems);
})->with([
    'a digit read wrong' => [['net' => '33,590'], ['sum_wrong']],
    'another load' => [['total' => '35,200', 'net' => '20,000'], ['weight_far']],
    'another driver and truck' => [['driver_name' => 'شخص آخر', 'plate' => '1'], ['driver', 'plate']],
    'no net weight' => [['net' => ''], ['net_missing']],
]);

it('knows a slip that was given for another trip from the same factory', function () {
    $site = Site::factory()->create();
    [$first, $second, $elsewhere] = [weighedTrip(data: ['loading_site_id' => $site->id]), weighedTrip(data: ['loading_site_id' => $site->id]), weighedTrip()];
    weigh($first);
    sendSlip($second);
    sendSlip($elsewhere);

    expect(slipProblems($second))->toBe([SlipProblem::SlipUsed->value])->and(slipProblems($elsewhere))->toBe([]);
});

it('lets staff put a confirmed weight right, with both in the history, and no photo change it', function () {
    $trip = weighedTrip();
    weigh($trip);
    weigh($trip, ['totalKg' => 49100, 'netKg' => 33900]);
    expect($trip->events()->where('type', ShipmentEventType::WeighSlip)->reorder()->latest('id')->first()->note)->toContain('33,900')->toContain('33,950')
        ->and($trip->weighSlip()->sole()->net_kg)->toBe(33900)
        ->and(refusal(fn () => sendSlip($trip->refresh()->load('driver.user'))))->toBe(Refusal::WrongStep);

    sendSlip($trip, Origin::staff(User::factory()->create()));
    expect($trip->weighSlip()->sole()->only('net_kg'))->toBe(['net_kg' => 33900])->and($trip->weighSlip()->sole()->isConfirmed())->toBeTrue();
});

it('takes nothing before the trip has a driver, or after it is closed or cancelled', function (ShipmentStatus $status) {
    $trip = weighedTrip($status);
    expect(refusal(fn () => weigh($trip)))->toBe(Refusal::WrongStep)->and(refusal(fn () => sendSlip($trip)))->toBe(Refusal::WrongStep)
        ->and(TripPapers::weighSlip($trip))->toBe(PaperState::None);
})->with([ShipmentStatus::Closed, ShipmentStatus::Cancelled]);

it('takes a slip on the road too, and leaves the truck where it is', function () {
    $trip = weighedTrip(ShipmentStatus::InTransit);
    sendSlip($trip);
    expect($trip->refresh()->status)->toBe(ShipmentStatus::InTransit)->and($trip->weighSlip)->not->toBeNull();
});

it('keeps a photo nobody can read for a person', function () {
    $this->reader->failure = new PaperNotRead('refused');
    $trip = weighedTrip();
    sendSlip($trip);

    expect($trip->refresh()->weighSlip?->net_kg)->toBeNull()->and($trip->paper(ShipmentPaperKind::WeighSlip))->not->toBeNull();
    weigh($trip);
    expect($trip->refresh()->loadedKg())->toBe(33950);
});

it('tells the driver through the app what to do about the slip', function () {
    openPhoneLogin();
    $trip = weighedTrip(ShipmentStatus::Assigned);
    $this->actingAs($trip->driver->user);
    expect($this->getJson('/api/v1/me/trip')->json('data.weigh_slip'))->toBeNull();
    app(MoveShipment::class)($trip, ShipmentStatus::AtLoading, asDriver($trip->driver));

    expect($this->getJson('/api/v1/me/trip')->json('data.weigh_slip.state'))->toBe('wanted');
    sendSlip($trip->refresh()->load('driver.user'));
    expect($this->getJson('/api/v1/me/trip')->json('data.weigh_slip.state'))->toBe('sent');
});

it('lets staff confirm, correct and add the photo on the shipment page', function () {
    // Livewire tidies away uploads that look a day old.
    $this->travelBack();
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $user = staff('admin');
    $user->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
    $this->actingAs($user);
    $trip = weighedTrip();
    sendSlip($trip);

    Livewire::test(ListShipments::class)->set('activeTab', 'to_weigh')->assertCanSeeTableRecords([$trip]);
    $page = Livewire::test(ViewShipment::class, ['record' => $trip->getRouteKey()])->assertSeeHtml('data-weigh-slip="waiting"');
    $page->callAction(onSlip('confirm'), ['net_kg' => '25.1'])->assertHasActionErrors(['net_kg']);
    $page = Livewire::test(ViewShipment::class, ['record' => $trip->getRouteKey()]);
    $page->callAction(onSlip('confirm'), ['net_kg' => '33,590'])->assertHasActionErrors(['net_kg']);
    $page = Livewire::test(ViewShipment::class, ['record' => $trip->getRouteKey()]);
    $page->callAction(onSlip('confirm'), ['net_kg' => '٣٣٬٩٥٠'])->assertHasNoActionErrors()->assertSeeHtml('data-weigh-slip="confirmed"');

    expect($trip->refresh()->loadedKg())->toBe(33950)->and($trip->weighSlip->confirmed_by)->toBe($user->id);
    $page->callAction(onSlip('photo'), ['file' => [UploadedFile::fake()->image('slip.jpg', 600, 900)]])->assertHasNoActionErrors();
    expect($trip->papers()->where('kind', ShipmentPaperKind::WeighSlip)->count())->toBe(2);
});
