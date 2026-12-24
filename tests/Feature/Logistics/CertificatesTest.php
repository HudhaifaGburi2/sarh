<?php

use App\Certificates\CertificateChecks;
use App\Certificates\CertificateFacts;
use App\Certificates\ConfirmCertificate;
use App\Certificates\Quantity;
use App\Certificates\RecordCertificate;
use App\Certificates\VoidCertificate;
use App\Enums\CertificateBasis;
use App\Enums\CertificateProblem as Problem;
use App\Enums\CertificateStatus;
use App\Enums\DriverStatus;
use App\Enums\Refusal;
use App\Enums\ShipmentEventType;
use App\Enums\ShipmentStatus;
use App\Enums\Source;
use App\Events\CertificateConfirmed;
use App\Events\CertificateNeedsReview;
use App\Http\Resources\PastTripResource;
use App\Models\CertificateSeal;
use App\Models\Driver;
use App\Models\LoadingCertificate;
use App\Models\Organization;
use App\Models\Shipment;
use App\Models\Site;
use App\Models\User;
use App\Shipments\ConfirmDelivery;
use App\Shipments\MoveShipment;
use App\Support\Origin;
use App\Support\PersonName;
use App\Support\Weight;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;

function loadingTrip(ShipmentStatus $status = ShipmentStatus::AtLoading, array $data = []): Shipment
{
    $driver = Driver::factory()->complete(DriverStatus::Approved)->create(['full_name' => 'سائق تجريبي أول المثال']);

    return Shipment::factory()->driven($status, $driver)->create($data);
}

/** @return list<string> */
function problemsOf(LoadingCertificate $certificate): array
{
    return $certificate->problems->map->value->all();
}

function officer(): Origin
{
    return Origin::staff(User::factory()->create());
}

beforeEach(function (): void {
    Queue::fake();
    $this->travelTo('2027-03-10 09:00:00');
});

it('counts a right row of the manufacturer at once: the truck is loaded, and has left', function () {
    Event::fake([CertificateConfirmed::class, CertificateNeedsReview::class]);
    $trip = loadingTrip();
    $certificate = giveCertificate($trip, [
        'number' => 'B-701', 'netKg' => 34810, 'volumeL' => 34000, 'seals' => ['1', '2', '3', '4'], 'leftAt' => CarbonImmutable::parse('2027-03-10 08:30:00'),
        'driverName' => 'سائق تجريبى اول', 'plate' => $trip->vehicle->plate_number, 'raw' => ['ملاحظات' => 'حار'],
    ]);

    expect($certificate->status)->toBe(CertificateStatus::Confirmed)->and(problemsOf($certificate))->toBe([])
        ->and($certificate->sealRows()->pluck('seal_no')->all())->toBe(['1', '2', '3', '4'])
        ->and($trip->refresh()->status)->toBe(ShipmentStatus::Departed)
        ->and($trip->events()->get()->map(fn ($event) => $event->to_status->value.' '.$event->occurred_at->format('H:i').' '.$event->source->value)->all())
        ->toBe(['loaded 08:30 excel', 'departed 08:30 excel']);
    Event::assertDispatched(CertificateConfirmed::class, fn ($event) => $event->certificate->is($certificate));
    Event::assertNotDispatched(CertificateNeedsReview::class);

    // The same again changes nothing; other values are refused.
    expect(giveCertificate($trip, ['number' => 'B-701', 'netKg' => 34810])->is($certificate))->toBeTrue()
        ->and(refusal(fn () => giveCertificate($trip, ['number' => 'B-702'])))->toBe(Refusal::CertificateDone)
        ->and(LoadingCertificate::count())->toBe(1)->and($trip->events()->count())->toBe(2);
});

it('finds what does not fit', function (array $row, array $problems) {
    $trip = loadingTrip();
    $trip->product->update(['density_min' => 0.95, 'density_max' => 1.06, 'grade_code' => '60/70']);
    $trip->vehicle->update(['tank_capacity_l' => 36000]);
    $good = ['number' => 'B-1', 'issuedOn' => '2027-03-10', 'netKg' => 34000, 'volumeL' => 34000, 'seals' => ['1', '2'], 'driverName' => 'سائق تجريبي', 'plate' => $trip->vehicle->plate_number.' X', 'product' => 'قير ٦٠/٧٠'];
    $certificate = giveCertificate($trip, [...$good, ...$row]);

    expect(problemsOf($certificate))->toBe(array_map(fn (Problem $problem) => $problem->value, $problems))
        ->and($certificate->isConfirmed())->toBe($problems === [])
        ->and($trip->refresh()->status)->toBe($problems === [] ? ShipmentStatus::Loaded : ShipmentStatus::AtLoading);
})->with([
    'all right' => [[], []],
    'no number' => [['number' => null], [Problem::NumberMissing]],
    'no date' => [['issuedOn' => null], [Problem::DateMissing]],
    'tomorrow' => [['issuedOn' => '2027-03-11'], [Problem::DateFuture]],
    'the day before is fine' => [['issuedOn' => '2027-03-09'], []],
    'an old one' => [['issuedOn' => '2027-03-07'], [Problem::DateEarly]],
    'no weight' => [['netKg' => null], [Problem::WeightMissing]],
    'half a load' => [['netKg' => 17000, 'volumeL' => 17000], [Problem::WeightFar]],
    'weight and litres do not fit' => [['volumeL' => 30000], [Problem::Density]],
    'more than the tank holds' => [['netKg' => 37000, 'volumeL' => 37000], [Problem::OverTank]],
    'another driver' => [['driverName' => 'شخص آخر مختلف'], [Problem::Driver]],
    'another truck' => [['plate' => '12345'], [Problem::Plate]],
    'another grade' => [['product' => 'قير 80/100'], [Problem::Product]],
    'a name without a grade' => [['product' => 'قير'], []],
    'a tank without seals' => [['seals' => []], [Problem::SealsMissing]],
    'no tank, no seals' => [['seals' => [], 'volumeL' => null], []],
    'the same seal twice' => [['seals' => ['1', '1']], [Problem::SealsRepeated]],
    'much at once' => [['number' => null, 'plate' => '1'], [Problem::NumberMissing, Problem::Plate]],
]);

it('lets a number and a seal be used once at each manufacturer', function () {
    $company = Organization::factory()->create();
    $sites = Site::factory()->count(2)->create(['organization_id' => $company->id]);
    $first = giveCertificate(loadingTrip(data: ['loading_site_id' => $sites[0]->id]), ['number' => 'B-1', 'seals' => ['11', '12']]);
    // The company's other site has the same numbers; another manufacturer has its own.
    $second = giveCertificate(loadingTrip(data: ['loading_site_id' => $sites[1]->id]), ['number' => 'B-1', 'seals' => ['12', '13']]);
    $elsewhere = giveCertificate(loadingTrip(), ['number' => 'B-1', 'seals' => ['11']]);

    expect($first->isConfirmed())->toBeTrue()->and($elsewhere->isConfirmed())->toBeTrue()
        ->and(problemsOf($second))->toBe(['number_used', 'seal_used'])
        ->and(refusal(fn () => app(ConfirmCertificate::class)($second, officer())))->toBe(Refusal::CertificateBlocked);

    // Taken back from the first trip, they are free again.
    app(VoidCertificate::class)($first, officer(), 'كُتب لشحنة أخرى');
    expect(app(ConfirmCertificate::class)($second->refresh(), officer())->isConfirmed())->toBeTrue()
        ->and(CertificateSeal::query()->where('issuer', "org:{$company->id}")->pluck('seal_no')->all())->toBe(['12', '13']);
});

it('lets the database refuse a number that two trips take in the same second', function () {
    $site = Site::factory()->create();
    $taken = giveCertificate(loadingTrip(data: ['loading_site_id' => $site->id]), ['number' => 'B-9']);
    $trip = loadingTrip(data: ['loading_site_id' => $site->id]);
    $late = LoadingCertificate::query()->create([...$taken->only(['issuer', 'certificate_no', 'issued_on', 'net_kg']), 'shipment_id' => $trip->id, 'basis' => CertificateBasis::Staff]);

    expect(refusal(fn () => app(ConfirmCertificate::class)->locked($trip, $late, officer())))->toBe(Refusal::CertificateBlocked);
});

it('waits for a person when something is odd, and goes on once they accept it', function () {
    Event::fake([CertificateNeedsReview::class]);
    $trip = loadingTrip();
    $certificate = giveCertificate($trip, ['netKg' => 20000]);
    giveCertificate($trip, ['netKg' => 20000]);
    Event::assertDispatchedTimes(CertificateNeedsReview::class, 1);
    giveCertificate($trip, ['netKg' => 20000, 'plate' => '1']);
    Event::assertDispatchedTimes(CertificateNeedsReview::class, 2);
    $certificate = giveCertificate($trip, ['netKg' => 20000]);
    expect($certificate->status)->toBe(CertificateStatus::NeedsReview)->and($trip->refresh()->status)->toBe(ShipmentStatus::AtLoading);

    $officer = officer();
    $confirmed = app(ConfirmCertificate::class)($certificate, $officer);
    expect($confirmed->confirmed_by)->toBe($officer->user->id)->and(problemsOf($confirmed))->toBe(['weight_far'])
        ->and($trip->refresh()->status)->toBe(ShipmentStatus::Loaded)
        ->and($trip->events()->sole()->only('source', 'user_id'))->toBe(['source' => Source::Admin, 'user_id' => $officer->user->id]);
});

it('keeps what the manufacturer wrote when staff correct a value', function () {
    $trip = loadingTrip();
    giveCertificate($trip, ['number' => null, 'raw' => ['ملاحظات' => 'حار']]);
    $facts = new CertificateFacts(number: 'B-5', issuedOn: '2027-03-10', netKg: 34000);
    $certificate = app(RecordCertificate::class)($trip, $facts, CertificateBasis::Staff, officer());

    expect($certificate->isConfirmed())->toBeTrue()->and($certificate->raw)->toBe(['ملاحظات' => 'حار'])->and($certificate->basis)->toBe(CertificateBasis::Staff)->and(LoadingCertificate::count())->toBe(1);
});

it('notes a certificate that comes after the truck, without moving the trip', function () {
    $trip = loadingTrip(ShipmentStatus::AtBorder);
    giveCertificate($trip);

    expect($trip->refresh()->status)->toBe(ShipmentStatus::AtBorder)
        ->and($trip->events()->sole()->only('type', 'to_status'))->toBe(['type' => ShipmentEventType::Certificate, 'to_status' => null]);
});

it('shows the loaded weight and the shortage only once the certificate is confirmed', function () {
    $trip = loadingTrip(ShipmentStatus::Arrived);
    $certificate = giveCertificate($trip, ['netKg' => 20000]);
    app(ConfirmDelivery::class)($trip, officer(), 33900, true);
    $trip->refresh();

    expect([$trip->shortageKg(), $trip->shortagePercent()])->toBe([null, 0.0])
        ->and((new PastTripResource($trip))->resolve()['weight'])->toBe(Weight::label($trip->planned_kg));

    app(VoidCertificate::class)($certificate, officer(), 'خطأ');
    giveCertificate($trip, ['netKg' => 34000]);
    expect($trip->refresh()->shortageKg())->toBe(100);
});

it('does not close a trip whose certificate was taken back', function () {
    $trip = loadingTrip();
    $certificate = giveCertificate($trip);
    app(ConfirmDelivery::class)(app(MoveShipment::class)($trip, ShipmentStatus::Delivered, officer()), officer(), 33950, true);
    app(VoidCertificate::class)($certificate, officer(), 'خطأ في الرقم');

    expect(refusal(fn () => app(MoveShipment::class)($trip, ShipmentStatus::Closed, officer())))->toBe(Refusal::NeedsCertificate);
    giveCertificate($trip, ['number' => 'B-2']);
    expect(app(MoveShipment::class)($trip, ShipmentStatus::Closed, officer())->status)->toBe(ShipmentStatus::Closed)
        ->and(refusal(fn () => app(VoidCertificate::class)($trip->certificate()->sole(), officer(), 'متأخر')))->toBe(Refusal::WrongStep);
});

it('takes no certificate for a trip without a driver or one that was cancelled', function () {
    expect(refusal(fn () => giveCertificate(Shipment::factory()->create())))->toBe(Refusal::WrongStep)
        ->and(refusal(fn () => giveCertificate(loadingTrip(ShipmentStatus::Cancelled))))->toBe(Refusal::WrongStep);
});

it('knows a truck by its long number', function (string $plate, string $written, bool $same) {
    $trip = loadingTrip();
    $trip->vehicle->update(['plate_number' => $plate]);
    expect(CertificateChecks::samePlate($written, $trip))->toBe($same);
})->with([
    ['11', '11 أ 54321', false], ['54321', '11 أ 54321', true], ['11', '11 أ', true], ['054321', '٥٤٣٢١ أربيل', true], ['98765', '54321 / 98765', true], ['5432', '54321', false], ['321', '54321', false],
]);

it('reads amounts as they are written', function (string|int|float|null $written, ?int $amount) {
    expect(Quantity::kg($written))->toBe($amount);
})->with([
    ['34810', 34810], ['34,810', 34810], ['34.810', 34810], ['34.81', 34810], [34.5, 34500], [34810, 34810], ['٣٤٫٨١', 34810], ['٣٤٬٨١٠', 34810], ['34.8 طن', 34800], ['34810 كغم.', 34810],
    ['500', null], ['', null], [null, null], ['0', null], ['طن', null], ['-', null], ['2000000', null],
    ['34,81', 34810], ['٣٤،٨١', 34810], ['34 810', 34810], ["34\u{00A0}810 كغم", 34810], ['34.81 طن (34810)', 34810], ['34.81 (34,800)', null], ['48.2 34.81', null], ['34 طن 50 كغم', null],
    ['34 م3', 34000], ['34 م³', 34000], ['34m3', 34000], ['34,000 لتر', 34000],
]);

it('reads numbers, dates and times as they are written', function () {
    $facts = CertificateFacts::fromText(' ٧٠٠ / ٢٦ أ ', '10/3/2027', '', ' ', null, null, '34', '34.81', "٠٠١ / ٠٠٢، 003\n004 - سيل", '١٤:٣٠');

    expect([$facts->number, $facts->issuedOn, $facts->driverName, $facts->plate, $facts->volumeL, $facts->netKg, $facts->seals])
        ->toBe(['700/26أ', '2027-03-10', null, null, 34000, 34810, ['001', '002', '003', '004']])
        // 14:30 in Baghdad.
        ->and($facts->leftAt->toIso8601String())->toBe('2027-03-10T11:30:00+00:00')
        ->and(CertificateFacts::fromText('1', null, null, null, null, null, null, null, null, '14:30')->leftAt)->toBeNull()
        ->and(CertificateFacts::fromText('1', '10/3/2027', null, null, null, null, null, null, null, '2:30:00 م')->leftAt->format('H:i'))->toBe('11:30')
        ->and(CertificateFacts::fromText('1', '10/3/2027', null, null, null, null, null, null, null, '12:15 AM')->leftAt->format('Y-m-d H:i'))->toBe('2027-03-09 21:15')
        ->and(CertificateFacts::fromText('1', '10/3/2027', null, null, null, null, null, null, null, '2027-03-11 01:15')->leftAt->toIso8601String())->toBe('2027-03-10T22:15:00+00:00')
        ->and($facts->differences(new CertificateFacts(number: '700-26أ', netKg: 34810, seals: ['004', '003', '002', '001'])))->toBe([])
        ->and($facts->differences(new CertificateFacts(number: '701', netKg: 34000, seals: ['001'])))->toBe(['number', 'net_kg', 'seals']);
});

it('reads a date however it stands in the cell', function (string $written) {
    expect(CertificateFacts::fromText('1', $written, null, null, null, null, null, null, null, null)->issuedOn)->toBe('2027-03-10');
})->with(['2027-03-10 08:30', '10/03/2027 08:30:00', '08:30 10/03/2027', '2027-03-10T00:00:00', '10/3/27', '10-3-27', '١٠/٣/٢٧', "10\u{200F}/3\u{200F}/2027", '10/3/2027م', 'الأربعاء 10/3/2027']);

it('reads the time of leaving however it stands in the cell', function (string $written, string $inBaghdad) {
    $at = CertificateFacts::fromText('1', '10/3/2027', null, null, null, null, null, null, null, $written)->leftAt;
    expect($at?->setTimezone('Asia/Baghdad')->format('d H:i'))->toBe($inBaghdad);
})->with([
    ['2:30 p.m.', '10 14:30'], ['2:30 a.m.', '10 02:30'], ['مساءً 2:30', '10 14:30'], ['م 2:30', '10 14:30'], ['2:30 مساءً', '10 14:30'], ['صباحاً 8:15', '10 08:15'], ['موعد 8:15', '10 08:15'],
    ['14:30:00', '10 14:30'], ['00:30 11/3/2027', '11 00:30'], ['11/3/2027م 08:30', '11 08:30'], ["\u{202B}2:30 م\u{202C}", '10 14:30'],
]);

it('takes no time that is on no clock', function () {
    $left = fn (string $written) => CertificateFacts::fromText('1', '10/3/2027', null, null, null, null, null, null, null, $written)->leftAt?->toDateTimeString();
    expect([$left('25:30'), $left('14:75'), $left('24:00')])->toBe([null, null, '2027-03-10 21:00:00']);
});

it('sees through signs that nobody sees in a number', function () {
    $facts = CertificateFacts::fromText("\u{202A}B-77\u{202C}", null, null, null, null, null, null, null, "\u{2066}11\u{2069} \u{FEFF}12", null);
    expect($facts->number)->toBe('B-77')->and($facts->seals)->toBe(['11', '12']);
});

it('knows a driver by two names', function (string $written, bool $same) {
    expect(PersonName::alike($written, 'سائق تجريبي أول المثال'))->toBe($same);
})->with([['سائق تجريبي', true], ['سائق المثال', true], ['سايق أوّل المثال', true], ['سائق تجریبی', true], ['سائق آخر', false], ['شخص آخر', false], ['سائق', true]]);

it('understands a certificate that has no litres and no seals, with kilograms beside the word ton', function () {
    $trip = loadingTrip(data: ['planned_kg' => 24500]);
    $trip->product->update(['grade_code' => '60/70']);
    $facts = CertificateFacts::fromText('90417', '2027-03-10', 'سائق تجريبي اول', $trip->vehicle->plate_number.'_81', 'اسفلت مركب 60/70', null, null, '24310 طن', null, null);
    $certificate = app(RecordCertificate::class)($trip, $facts, CertificateBasis::Staff, officer());

    expect(problemsOf($certificate))->toBe([])->and($certificate->isConfirmed())->toBeTrue()->and($certificate->net_kg)->toBe(24310);
});
