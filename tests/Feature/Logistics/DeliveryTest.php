<?php

use App\Enums\CertificateStatus;
use App\Enums\DriverStatus;
use App\Enums\PaperState;
use App\Enums\PaymentMethod;
use App\Enums\PayState;
use App\Enums\ReadingStatus;
use App\Enums\Refusal;
use App\Enums\ShipmentEventType;
use App\Enums\ShipmentPaperKind;
use App\Enums\ShipmentStatus;
use App\Enums\SiteType;
use App\Enums\Source;
use App\Events\DeliveryConfirmed;
use App\Events\DriverPaid;
use App\Events\ShipmentPaperRead;
use App\Merchants\MerchantOrders;
use App\Models\Driver;
use App\Models\DriverPayment;
use App\Models\Order;
use App\Models\Organization;
use App\Models\Shipment;
use App\Models\ShipmentLocation;
use App\Models\ShipmentPaper;
use App\Models\User;
use App\Shipments\CancelShipment;
use App\Shipments\ConfirmDelivery;
use App\Shipments\MoveShipment;
use App\Shipments\Papers\SendPaper;
use App\Shipments\Papers\TripPapers;
use App\Shipments\Pay\ChangeFee;
use App\Shipments\Pay\PayDriver;
use App\Shipments\Pay\VoidPayment;
use App\Shipments\RecordPosition;
use App\Shipments\TripRules;
use App\Support\Origin;
use App\Support\Position;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** A loaded truck on its way abroad, with a confirmed certificate of 34 tons and a fee of 1,250 USD. */
function roadTrip(ShipmentStatus $status = ShipmentStatus::Arrived, array $with = []): Shipment
{
    $trip = Shipment::factory()->driven(ShipmentStatus::AtLoading)->create(['driver_fee' => 1250, ...$with]);
    giveCertificate($trip);
    $trip->refresh()->update(['status' => $status, 'delivered_at' => $status === ShipmentStatus::Delivered ? now() : null]);

    return $trip->refresh()->load(['driver.user', 'loadingSite', 'destination']);
}

function accounts(?string $key = null): Origin
{
    return Origin::staff(User::query()->where('email', 'accounts@example.com')->first() ?? User::factory()->create(['email' => 'accounts@example.com']), $key);
}

function sendReceipt(Shipment $trip, ?Origin $by = null): ShipmentPaper
{
    return app(SendPaper::class)($trip, ShipmentPaperKind::Receipt, UploadedFile::fake()->image('receipt.jpg', 900, 1200), $by ?? asDriver($trip->driver));
}

function payFor(Shipment $trip, string $amount, ?Origin $by = null): DriverPayment
{
    return app(PayDriver::class)($trip, $amount, PaymentMethod::Cash, now(), $by ?? accounts());
}

beforeEach(function (): void {
    Storage::fake(ShipmentPaper::DISK);
    fakePaperReader();
});

it('ends the trip with a photo of the receipt, which nobody reads', function () {
    Event::fake([ShipmentPaperRead::class]);
    $trip = roadTrip();
    expect(TripPapers::receipt($trip))->toBe(PaperState::Wanted)->and(TripRules::next($trip))->toBeNull();

    $paper = sendReceipt($trip);
    $trip = $trip->fresh();

    expect($trip->status)->toBe(ShipmentStatus::Delivered)->and($trip->delivered_at)->not->toBeNull()
        ->and($paper->refresh()->status)->toBe(ReadingStatus::Kept)->and($paper->photo())->not->toBeNull()
        ->and($trip->driver->liveTrip())->toBeNull()
        ->and(TripPapers::receipt($trip))->toBe(PaperState::Sent)
        ->and($trip->certificate->isConfirmed())->toBeTrue()
        ->and($trip->events()->get()->last()->only('to_status', 'note'))->toBe(['to_status' => ShipmentStatus::Delivered, 'note' => null]);
    Event::assertNotDispatched(ShipmentPaperRead::class);
});

it('takes a better photo until the office has confirmed the delivery', function () {
    $trip = roadTrip();
    sendReceipt($trip);
    sendReceipt($trip);
    expect($trip->papers()->where('kind', ShipmentPaperKind::Receipt)->count())->toBe(2);

    app(ConfirmDelivery::class)($trip, accounts(), 33900, true);
    expect(refusal(fn () => sendReceipt($trip)))->toBe(Refusal::DeliveryDone)
        ->and(refusal(fn () => sendReceipt($trip, accounts())))->toBeNull()
        ->and(TripPapers::receipt($trip->fresh()))->toBe(PaperState::Confirmed);
});

it('takes a receipt from a driver who forgot to say they arrived, but not from the middle of the road', function () {
    expect(sendReceipt($trip = roadTrip(ShipmentStatus::InTransit))->shipment->fresh()->status)->toBe(ShipmentStatus::Delivered)
        ->and($trip->events()->pluck('to_status')->filter()->map->value->all())->not->toContain('arrived')
        ->and(refusal(fn () => sendReceipt(roadTrip(ShipmentStatus::AtBorder))))->toBe(Refusal::WrongStep)
        ->and(refusal(fn () => sendReceipt(Shipment::factory()->driven(ShipmentStatus::AtLoading)->create()->load('driver.user'))))->toBe(Refusal::WrongStep)
        ->and(refusal(fn () => sendReceipt(roadTrip(ShipmentStatus::AtBorder), accounts())))->toBeNull();
});

it('lets a driver say there was no receipt, and writes it down', function () {
    $trip = roadTrip();
    app(MoveShipment::class)($trip, ShipmentStatus::Delivered, asDriver($trip->driver));

    expect($trip->fresh()->status)->toBe(ShipmentStatus::Delivered)
        ->and($trip->events()->get()->last()->note)->toBe('بلا وصل تسليم')
        ->and(TripPapers::receipt($trip->fresh()))->toBe(PaperState::Wanted);
    sendReceipt($trip);
    expect(TripPapers::receipt($trip->fresh()))->toBe(PaperState::Sent)->and($trip->fresh()->status)->toBe(ShipmentStatus::Delivered);
});

it('confirms what arrived and works out what is missing', function (?int $received, ?int $shortage, float $percent, string $note) {
    Event::fake([DeliveryConfirmed::class]);
    $trip = app(ConfirmDelivery::class)(roadTrip(), accounts(), $received, true, 'تفريغ ليلي');

    expect($trip->status)->toBe(ShipmentStatus::Delivered)->and($trip->delivery_confirmed_at)->not->toBeNull()
        ->and($trip->shortageKg())->toBe($shortage)->and($trip->shortagePercent())->toBe($percent)
        ->and($trip->events()->get()->last()->only('type', 'note'))->toBe(['type' => ShipmentEventType::Delivery, 'note' => $note]);
    Event::assertDispatchedTimes(DeliveryConfirmed::class, 1);
})->with([
    'a little short' => [33900, 100, 0.29, '33.9 طن · النقص 100 كغم (0.29%) · السيلات سليمة · تفريغ ليلي'],
    'exactly' => [34000, 0, 0.0, '34 طن · السيلات سليمة · تفريغ ليلي'],
    'more than loaded' => [34050, -50, 0.0, '34.05 طن · السيلات سليمة · تفريغ ليلي'],
    'nobody weighed it' => [null, null, 0.0, 'لم يُوزن عند الزبون · السيلات سليمة · تفريغ ليلي'],
]);

it('puts a delivery right until the trip is closed', function () {
    $confirm = app(ConfirmDelivery::class);
    expect(refusal(fn () => $confirm(roadTrip(ShipmentStatus::AtBorder), accounts(), 34000, true)))->toBe(Refusal::WrongStep);

    $trip = $confirm(roadTrip(), accounts(), 3400, true);
    $trip = $confirm($trip, accounts(), 34000, false, 'سيل مكسور');
    expect($trip->received_kg)->toBe(34000)->and($trip->seals_intact)->toBeFalse()
        ->and($trip->events()->where('type', ShipmentEventType::Delivery)->count())->toBe(2)
        // Anyone but the office confirms once.
        ->and(refusal(fn () => $confirm($trip, new Origin(User::factory()->create(), Source::App), 1, true)))->toBe(Refusal::DeliveryDone);

    app(MoveShipment::class)($trip, ShipmentStatus::Closed, accounts());
    expect(refusal(fn () => $confirm($trip, accounts(), 33000, true)))->toBe(Refusal::WrongStep);
});

it('knows no shortage where no certificate said what was loaded', function () {
    $trip = Shipment::factory()->driven(ShipmentStatus::Arrived)->create();
    $trip->loadingSite->update(['type' => SiteType::Port]);

    expect(app(ConfirmDelivery::class)($trip, accounts(), 33000, null)->shortageKg())->toBeNull();
});

it('counts only a confirmed certificate as what was loaded', function () {
    openPhoneLogin();
    $order = Order::factory()->create();
    $trip = roadTrip(with: ['order_id' => $order->id]);
    // The photo was read as 43 tons, and nobody has looked at it yet.
    $trip->certificate->update(['status' => CertificateStatus::NeedsReview, 'net_kg' => 43000]);
    app(MoveShipment::class)($trip, ShipmentStatus::Delivered, accounts());
    expect(MerchantOrders::progress($order->load('shipments.certificate'))['delivered'])->toBe(34000);
    $this->actingAs($trip->driver->user)->getJson('/api/v1/me/trips', ['Accept-Language' => 'en'])->assertJsonPath('data.0.weight', '34 t');

    $trip = app(ConfirmDelivery::class)($trip, accounts(), 34000, true);
    expect($trip->shortageKg())->toBeNull()->and($trip->shortagePercent())->toBe(0.0)
        ->and($trip->events()->get()->last()->note)->toBe('34 طن · السيلات سليمة');
    $trip->certificate->update(['status' => CertificateStatus::Confirmed, 'net_kg' => 34100]);
    expect($trip->refresh()->shortageKg())->toBe(100);
});

it('pays a driver in parts, never more than the fee', function () {
    Event::fake([DriverPaid::class]);
    $trip = roadTrip(ShipmentStatus::InTransit);
    expect($trip->payState())->toBe(PayState::Later);

    payFor($trip, '250');
    expect($trip->refresh()->payState())->toBe(PayState::Later)->and($trip->unpaid())->toBe('1000.00');

    $trip->update(['status' => ShipmentStatus::Delivered, 'delivered_at' => now()]);
    expect($trip->payState())->toBe(PayState::Part)
        ->and(Shipment::query()->payDue()->count())->toBe(1)
        ->and(refusal(fn () => payFor($trip, '1000.01')))->toBe(Refusal::AboveFee);

    $last = payFor($trip, '1000.00');
    expect($trip->refresh()->payState())->toBe(PayState::Paid)->and($trip->driver_paid)->toBe('1250.00')->and($trip->driver_paid_at)->not->toBeNull()
        ->and(Shipment::query()->payDue()->count())->toBe(0)
        ->and(refusal(fn () => payFor($trip, '0.01')))->toBe(Refusal::AboveFee);
    Event::assertDispatchedTimes(DriverPaid::class, 2);

    app(VoidPayment::class)($last, accounts(), 'سُجلت مرتين');
    app(VoidPayment::class)($last, accounts(), 'مرة ثانية');
    expect($trip->refresh()->payState())->toBe(PayState::Part)->and($trip->driver_paid)->toBe('250.00')->and($trip->driver_paid_at)->toBeNull()
        ->and($last->refresh()->void_reason)->toBe('سُجلت مرتين')
        ->and($trip->payments()->count())->toBe(2);
});

it('writes a payment that was sent twice once', function () {
    $trip = roadTrip(ShipmentStatus::Delivered);
    $key = 'admin:1:'.Str::uuid();
    $first = payFor($trip, '100', accounts($key));

    expect(payFor($trip, '100', accounts($key))->is($first))->toBeTrue()->and($trip->refresh()->driver_paid)->toBe('100.00');
});

it('needs a fee and a driver before it pays', function () {
    expect(refusal(fn () => payFor(roadTrip(with: ['driver_fee' => null]), '10')))->toBe(Refusal::NoFee)
        ->and(refusal(fn () => payFor(Shipment::factory()->create(['driver_fee' => 100]), '10')))->toBe(Refusal::WrongStep);
});

it('changes the fee with a reason, not below what was paid', function () {
    $trip = roadTrip(ShipmentStatus::Delivered);
    $change = app(ChangeFee::class);
    payFor($trip, '1250');
    expect(refusal(fn () => $change($trip, '1000', 'USD', accounts(), 'خطأ')))->toBe(Refusal::BelowPaid)
        ->and(refusal(fn () => $change($trip, '2000', 'IQD', accounts(), 'خطأ')))->toBe(Refusal::BelowPaid);

    $change($trip, '1300', 'USD', accounts(), 'انتظر يومين على الحدود');
    expect($trip->refresh()->payState())->toBe(PayState::Part)->and($trip->unpaid())->toBe('50.00')->and($trip->driver_paid_at)->toBeNull()
        ->and($trip->events()->get()->last()->only('type', 'note'))->toBe(['type' => ShipmentEventType::Fee, 'note' => "\u{2066}1,300 USD\u{2069} ← \u{2066}1,250 USD\u{2069}. انتظر يومين على الحدود"]);
});

it('owes nothing for a trip that was cancelled, or that has no fee', function () {
    expect(roadTrip(ShipmentStatus::Cancelled)->payState())->toBe(PayState::None)
        ->and(roadTrip(ShipmentStatus::Delivered, ['driver_fee' => null])->payState())->toBe(PayState::None)
        ->and(Shipment::query()->payDue()->count())->toBe(0);
});

it('does not say that the rest of an advance is still to come once the trip is cancelled', function () {
    openPhoneLogin();
    $trip = roadTrip(ShipmentStatus::InTransit);
    payFor($trip, '250');
    app(CancelShipment::class)($trip, accounts(), 'عطل');

    expect($trip->refresh()->owed())->toBe('0.00')->and($trip->payState())->toBe(PayState::Part);
    $this->actingAs($trip->driver->user)->getJson('/api/v1/me/trips', ['Accept-Language' => 'ar'])->assertOk()
        ->assertJsonPath('data.0.pay.paid', '250 دولار')->assertJsonPath('data.0.pay.left', null)->assertJsonPath('owed', []);
});

it('has a database that refuses to pay more than the fee', function () {
    $trip = roadTrip(ShipmentStatus::Delivered);
    expect(fn () => DB::table('shipments')->where('id', $trip->id)->update(['driver_paid' => 1251]))->toThrow(QueryException::class)
        ->and(fn () => DB::table('shipments')->where('id', $trip->id)->update(['driver_fee' => null, 'driver_paid' => 1]))->toThrow(QueryException::class);
});

it('keeps where a truck was only during its trip', function (ShipmentStatus $status, ?int $deliveredMinutesAgo, bool $kept) {
    $trip = Shipment::factory()->driven($status)->create(['delivered_at' => $deliveredMinutesAgo === null ? null : now()->subMinutes($deliveredMinutesAgo)]);
    app(RecordPosition::class)($trip->load('driver.user'), new Position(33.31, 44.36, 20), asDriver($trip->driver));

    expect(ShipmentLocation::query()->count())->toBe((int) $kept);
})->with([
    'before it began' => [ShipmentStatus::Assigned, null, false], 'at loading' => [ShipmentStatus::AtLoading, null, true], 'on the road' => [ShipmentStatus::InTransit, null, true],
    'just delivered' => [ShipmentStatus::Delivered, 5, true], 'long delivered' => [ShipmentStatus::Delivered, 20, false],
    'closed' => [ShipmentStatus::Closed, 5, false], 'cancelled' => [ShipmentStatus::Cancelled, null, false],
]);

it('forgets where trucks were 90 days after the trip, and keeps the steps', function () {
    $old = roadTrip(ShipmentStatus::InTransit);
    $running = roadTrip(ShipmentStatus::InTransit);

    foreach ([$old, $running] as $trip) {
        app(MoveShipment::class)($trip, ShipmentStatus::Arrived, asDriver($trip->driver), new Position(31.9, 35.9));
        app(RecordPosition::class)($trip->refresh(), new Position(31.95, 35.93, 10), asDriver($trip->driver));
    }
    expect($old->lastLocation->latitude)->toBe('31.950000');
    $steps = $old->events()->count();
    app(MoveShipment::class)($old, ShipmentStatus::Delivered, accounts());

    $this->travel(89)->days();
    $this->artisan('trips:forget')->assertSuccessful();
    expect(ShipmentLocation::query()->count())->toBe(4);

    $this->travel(2)->days();
    $this->artisan('trips:forget')->assertSuccessful();
    expect($old->locations()->count())->toBe(0)->and($old->events()->whereNotNull('latitude')->count())->toBe(0)->and($old->events()->count())->toBe($steps + 1)
        ->and($running->locations()->count())->toBe(2)->and($running->events()->whereNotNull('latitude')->count())->toBe(1);
});

it('shows the driver their trips, what was paid and what is still owed', function () {
    openPhoneLogin();
    $driver = Driver::factory()->complete(DriverStatus::Approved)->create();
    $make = function (ShipmentStatus $status, array $with = []) use ($driver): Shipment {
        $trip = Shipment::factory()->driven($status, $driver)->create(['driver_fee' => 1250, 'delivered_at' => now(), ...$with]);

        return $trip->load('driver.user');
    };
    $paid = $make(ShipmentStatus::Closed, ['assigned_at' => now()->subDays(9)]);
    payFor($paid, '1250');
    $part = $make(ShipmentStatus::Delivered, ['assigned_at' => now()->subDays(5)]);
    app(VoidPayment::class)(payFor($part, '50'), accounts(), 'خطأ');
    payFor($part, '250.50');
    $dinars = $make(ShipmentStatus::Delivered, ['assigned_at' => now()->subDays(3), 'driver_fee' => 1500000, 'driver_fee_currency' => 'IQD']);
    $make(ShipmentStatus::Cancelled, ['assigned_at' => now()->subDays(2), 'delivered_at' => null]);
    $make(ShipmentStatus::AtBorder);
    roadTrip(ShipmentStatus::Delivered);

    $answer = $this->actingAs($driver->user)->getJson('/api/v1/me/trips', ['Accept-Language' => 'ar'])->assertOk()
        ->assertJsonCount(4, 'data')->assertJsonPath('delivered', 3)->assertJsonPath('owed.*.text', ['1,500,000 دينار', '999.50 دولار'])
        ->assertJsonPath('data.*.pay.state', ['none', 'due', 'part', 'paid'])
        ->assertJsonPath('data.1.tracking_no', $dinars->tracking_no)
        ->assertJsonPath('data.2.receipt', ['state' => 'wanted', 'text' => 'لم يصلنا وصل التسليم.'])
        ->assertJsonPath('data.2.pay', [
            'state' => 'part', 'text' => 'دُفع جزء منها', 'fee' => '1,250 دولار', 'paid' => '250.50 دولار', 'left' => '999.50 دولار',
            'payments' => [['amount' => '250.50 دولار', 'on' => now()->toDateString(), 'method' => 'نقداً']],
        ])
        ->assertJsonPath('data.3.pay.left', null);
    expect($answer->content())->not->toContain($part->destination->name);
});

it('tells a company\'s driver only that the company is paid', function () {
    openPhoneLogin();
    $trip = roadTrip(ShipmentStatus::Delivered);
    $trip->update(['carrier_id' => Organization::factory()->create(['name' => 'شركة النقل التجريبية'])->id]);
    payFor($trip, '100');

    $this->actingAs($trip->driver->user)->getJson('/api/v1/me/trips', ['Accept-Language' => 'ar'])->assertOk()
        ->assertJsonPath('data.0.pay', ['state' => 'company', 'text' => 'تُدفع إلى شركة النقل التجريبية'])->assertJsonPath('owed', []);
});

it('hears a receipt, a delivery without one and a place through the API, only for the driver\'s own trip', function () {
    openPhoneLogin();
    $trip = roadTrip();
    $path = "/api/v1/me/trips/{$trip->tracking_no}";
    $this->actingAs($trip->driver->user);

    $this->getJson('/api/v1/me/trip')->assertJsonPath('data.receipt.state', 'wanted')->assertJsonPath('data.locate', true)->assertJsonPath('data.next', null);
    $this->postJson("{$path}/position", ['latitude' => 31.95, 'longitude' => 35.93, 'accuracy' => 14.6, 'at' => now()->subMinute()->toIso8601String()])->assertNoContent();
    expect($trip->lastLocation->only('latitude', 'accuracy_m', 'source'))->toBe(['latitude' => '31.950000', 'accuracy_m' => 15, 'source' => Source::App]);
    $this->postJson("{$path}/position", ['latitude' => 95, 'longitude' => 35])->assertStatus(422);
    $this->postJson("{$path}/position", [])->assertStatus(422);

    $this->postJson("{$path}/papers/receipt", ['file' => UploadedFile::fake()->image('r.jpg', 900, 1200)])->assertOk()
        ->assertJsonPath('data.status.value', 'delivered')->assertJsonPath('data.receipt.state', 'sent');
    $this->getJson('/api/v1/me/trip')->assertJsonPath('data', null);
    $this->postJson("{$path}/papers/invoice", ['file' => UploadedFile::fake()->image('r.jpg', 900, 1200)])->assertNotFound();

    $other = roadTrip();
    $this->postJson("/api/v1/me/trips/{$other->tracking_no}/position", ['latitude' => 31, 'longitude' => 35])->assertNotFound();
    $this->actingAs($other->driver->user)->postJson("/api/v1/me/trips/{$other->tracking_no}/steps", ['step' => 'delivered'])->assertOk()->assertJsonPath('data.receipt.state', 'wanted');
});

it('tells the office of a delivery that a driver reported, not of its own', function () {
    $staff = staff('admin');
    sendReceipt($trip = roadTrip());
    app(MoveShipment::class)(roadTrip(), ShipmentStatus::Delivered, accounts());

    expect($staff->notifications()->count())->toBe(1)
        ->and($staff->notifications()->first()->data['title'])->toBe("سُلّمت الشحنة {$trip->tracking_no}");
});

it('says on the privacy page that the truck\'s place is saved, and for how long', function (string $locale, string $sentence) {
    $this->refreshApplicationWithLocale($locale);
    $this->get("/{$locale}/legal/privacy")->assertOk()->assertSee($sentence);
})->with([['ar', 'ونحذفه بعد التسليم بـ 90 يوماً'], ['en', 'delete it 90 days after the delivery']]);
