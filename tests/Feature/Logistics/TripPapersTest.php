<?php

use App\Certificates\CertificateFacts;
use App\Certificates\RecordCertificate;
use App\Drivers\Reading\PaperNotRead;
use App\Enums\CertificateBasis;
use App\Enums\CertificateStatus;
use App\Enums\DriverStatus;
use App\Enums\PaperState;
use App\Enums\ReadingStatus;
use App\Enums\Refusal;
use App\Enums\ShipmentPaperKind;
use App\Enums\ShipmentStatus;
use App\Events\CertificateNeedsReview;
use App\Events\ShipmentPaperRead;
use App\Jobs\ReadShipmentPaper;
use App\Models\Driver;
use App\Models\LoadingCertificate;
use App\Models\Shipment;
use App\Models\ShipmentPaper;
use App\Models\User;
use App\Shipments\ConfirmDelivery;
use App\Shipments\MoveShipment;
use App\Shipments\Papers\SendPaper;
use App\Shipments\Papers\TripPapers;
use App\Support\Origin;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

function consentingTrip(ShipmentStatus $status = ShipmentStatus::AtLoading): Shipment
{
    $driver = Driver::factory()->complete(DriverStatus::Approved)->create(['reading_consent_at' => now()]);

    return Shipment::factory()->driven($status, $driver)->create()->load('driver.user');
}

function sendCertificate(Shipment $trip, ?Origin $by = null): ShipmentPaper
{
    return app(SendPaper::class)($trip, ShipmentPaperKind::Certificate, UploadedFile::fake()->image('bojer.jpg', 900, 1200), $by ?? asDriver($trip->driver));
}

/** What the manufacturer's sheet says about the same certificate as FakePaperReader's photo. */
const ROW = ['number' => 'P-7001', 'netKg' => 34000, 'volumeL' => 33000, 'seals' => ['5001', '5002', '5003', '5004']];

beforeEach(function (): void {
    Storage::fake(ShipmentPaper::DISK);
    $this->reader = fakePaperReader();
});

it('lets the driver go once the photo is sent; a person confirms what was read', function () {
    Event::fake([ShipmentPaperRead::class, CertificateNeedsReview::class]);
    $trip = consentingTrip(ShipmentStatus::Assigned);
    $paper = sendCertificate($trip);
    $certificate = $trip->certificate()->sole();

    expect($trip->refresh()->status)->toBe(ShipmentStatus::AtLoading)
        ->and($trip->events()->get()->map(fn ($event) => $event->type->value)->all())->toBe(['status', 'paper'])
        ->and($paper->refresh()->status)->toBe(ReadingStatus::Check)->and($paper->photo())->not->toBeNull()
        ->and($certificate->only('certificate_no', 'net_kg', 'volume_l', 'seals', 'basis', 'status', 'created_by'))->toBe([
            'certificate_no' => 'P-7001', 'net_kg' => 34000, 'volume_l' => 33000, 'seals' => ['5001', '5002', '5003', '5004'],
            'basis' => CertificateBasis::Photo, 'status' => CertificateStatus::NeedsReview, 'created_by' => null,
        ])
        ->and($certificate->problems)->toBeEmpty()
        ->and(TripPapers::certificate($trip))->toBe(PaperState::Sent);
    Event::assertDispatched(ShipmentPaperRead::class, fn ($event) => $event->paper->is($paper));
    Event::assertDispatched(CertificateNeedsReview::class);
    // What was read is not lying open in the database.
    expect(DB::table('shipment_papers')->value('values'))->not->toContain('P-7001');
});

it('confirms by itself when the photo and the manufacturer say the same, in either order', function (bool $photoFirst) {
    $trip = consentingTrip();
    $photoFirst && sendCertificate($trip);
    giveCertificate($trip, ROW);
    $photoFirst || sendCertificate($trip);
    $certificate = $trip->certificate()->sole();

    expect($certificate->isConfirmed())->toBeTrue()->and($certificate->basis)->toBe(CertificateBasis::Manufacturer)
        ->and($trip->refresh()->status)->toBe(ShipmentStatus::Loaded)->and(TripPapers::certificate($trip))->toBe(PaperState::Confirmed)
        ->and(refusal(fn () => sendCertificate($trip)))->toBe(Refusal::CertificateDone);
})->with(['photo first' => true, 'sheet first' => false]);

it('asks a person when the photo and the manufacturer differ, in either order', function (bool $photoFirst) {
    $trip = consentingTrip();
    $photoFirst && sendCertificate($trip);
    giveCertificate($trip, [...ROW, 'netKg' => 33000]);
    $photoFirst || sendCertificate($trip);
    $certificate = $trip->certificate()->sole();

    expect($certificate->status)->toBe(CertificateStatus::NeedsReview)->and($certificate->net_kg)->toBe(33000)
        ->and($certificate->problems->map->value->all())->toBe(['photo_differs'])
        // The truck does not go back.
        ->and($trip->refresh()->status)->toBe($photoFirst ? ShipmentStatus::AtLoading : ShipmentStatus::Loaded);
})->with(['photo first' => true, 'sheet first' => false]);

it('confirms after all when a second photo agrees', function () {
    $trip = consentingTrip();
    $this->reader->change = ['weight' => '33.0'];
    sendCertificate($trip);
    giveCertificate($trip, ROW);
    $this->reader->change = [];
    sendCertificate($trip);

    expect($trip->certificate()->sole()->isConfirmed())->toBeTrue()->and($trip->papers()->count())->toBe(2)->and($trip->refresh()->status)->toBe(ShipmentStatus::Loaded);
});

it('does not hold a row nobody could read against the manufacturer', function () {
    $trip = consentingTrip();
    $this->reader->change = ['certificate_no' => 'P-7?01'];
    $this->reader->problems = ['certificate_no' => 'unreadable'];
    sendCertificate($trip);
    expect($trip->certificate()->sole())->certificate_no->toBe('P-7?01')->problems->map->value->all()->toBe(['photo_unclear']);

    giveCertificate($trip, ROW);
    expect($trip->certificate()->sole()->isConfirmed())->toBeTrue();
});

it('asks once for another photo when it shows something else, then believes the driver', function () {
    $trip = consentingTrip();
    $this->reader->found = false;
    sendCertificate($trip);
    expect(TripPapers::certificate($trip->refresh()))->toBe(PaperState::Again)->and(LoadingCertificate::count())->toBe(0);

    sendCertificate($trip);
    expect(TripPapers::certificate($trip->fresh()))->toBe(PaperState::Sent)
        ->and($trip->certificate()->sole()->problems->map->value->all())->toBe(['number_missing', 'date_missing', 'weight_missing']);
});

it('hands the photo to a person when nobody may or can read it', function (Closure $given, string $reason) {
    $trip = consentingTrip();
    $given($trip, $this->reader);
    $paper = sendCertificate($trip);

    expect($paper->refresh()->only('status', 'reason'))->toBe(['status' => ReadingStatus::Failed, 'reason' => $reason])
        ->and($trip->certificate()->sole()->isBlocked())->toBeTrue()->and(TripPapers::certificate($trip))->toBe(PaperState::Sent);
})->with([
    'no provider' => [fn ($trip, $reader) => $reader->ready = false, 'not set up'],
    'no consent' => [fn ($trip) => $trip->driver->update(['reading_consent_at' => null]), 'no consent'],
    'too many today' => [fn () => config(['sarh.reading.per_day_total' => 0]), 'limit reached'],
    'provider down' => [fn ($trip, $reader) => $reader->failure = new PaperNotRead('overloaded'), 'overloaded'],
]);

it('leaves the certificate of a closed trip alone when its photo is read late', function () {
    Queue::fake();
    $officer = Origin::staff(staff('admin'));
    $trip = consentingTrip(ShipmentStatus::Arrived);
    $certificate = giveCertificate($trip);
    $paper = sendCertificate($trip, $officer);
    app(ConfirmDelivery::class)($trip, $officer, 33900, true);
    app(MoveShipment::class)($trip, ShipmentStatus::Closed, $officer);
    Queue::pushed(ReadShipmentPaper::class)->each(fn (ReadShipmentPaper $job) => app()->call([$job, 'handle']));

    expect($paper->refresh()->status)->toBe(ReadingStatus::Check)->and($certificate->refresh()->isConfirmed())->toBeTrue();
});

it('gives a photo whose reading was lost to a person', function () {
    Queue::fake();
    $trip = consentingTrip();
    $paper = sendCertificate($trip);
    Queue::assertPushedOn('papers', ReadShipmentPaper::class);
    expect(TripPapers::certificate($trip))->toBe(PaperState::Reading);

    $this->artisan('trips:tick')->assertSuccessful();
    expect($paper->refresh()->status)->toBe(ReadingStatus::Queued);
    $this->travel(6)->minutes();
    $this->artisan('trips:tick')->assertSuccessful();
    expect($paper->refresh()->status)->toBe(ReadingStatus::Failed)->and(TripPapers::certificate($trip->fresh()))->toBe(PaperState::Sent)->and(LoadingCertificate::count())->toBe(1);
});

it('never lets a photo replace what staff typed', function () {
    $trip = consentingTrip();
    $facts = giveCertificate($trip, [...ROW, 'number' => 'P-9'])->facts();
    $trip->certificate()->sole()->update(['status' => CertificateStatus::NeedsReview]);
    app(RecordCertificate::class)($trip, new CertificateFacts(number: 'P-9', issuedOn: $facts->issuedOn), CertificateBasis::Staff, Origin::staff(User::factory()->create()));
    sendCertificate($trip);

    expect($trip->certificate()->sole())->certificate_no->toBe('P-9')->net_kg->toBeNull()->basis->toBe(CertificateBasis::Staff);
});

it('takes a photo from a file, as the bot has it, once for each key', function () {
    $trip = consentingTrip();
    $path = tempnam(sys_get_temp_dir(), 'bot');
    $photo = UploadedFile::fake()->image('x.jpg', 900, 1200);
    copy($photo->getRealPath(), $path);
    $send = fn () => app(SendPaper::class)($trip, ShipmentPaperKind::Certificate, $path, asDriver($trip->driver, 'wamid.1'));

    expect($send()->is($send()))->toBeTrue()->and(ShipmentPaper::count())->toBe(1)->and(is_file($path))->toBeTrue();
    file_put_contents($path, 'not a photo');
    expect(fn () => app(SendPaper::class)($trip, ShipmentPaperKind::Certificate, $path, asDriver($trip->driver)))->toThrow(ValidationException::class);
    unlink($path);
});

it('takes no photo before there is a trip, or after it', function (ShipmentStatus $status) {
    expect(refusal(fn () => sendCertificate(consentingTrip($status))))->toBe(Refusal::WrongStep);
})->with([ShipmentStatus::Planned, ShipmentStatus::Cancelled, ShipmentStatus::Closed, ShipmentStatus::Delivered]);

it('takes the photo from the driver app and shows what comes next', function () {
    openPhoneLogin();
    $this->refreshApplicationWithLocale('ar');
    openPhoneLogin();
    Storage::fake(ShipmentPaper::DISK);
    fakePaperReader();
    $trip = consentingTrip();
    $url = "/api/v1/me/trips/{$trip->tracking_no}/papers/certificate";
    $photo = fn () => UploadedFile::fake()->image('bojer.jpg', 900, 1200);
    $this->actingAs($trip->driver->user);

    $this->getJson('/api/v1/me/trip')->assertJsonPath('data.certificate.state', 'wanted')->assertJsonPath('data.next', null);
    $this->postJson($url, ['file' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')])->assertJsonValidationErrors('file');
    $this->postJson($url)->assertJsonValidationErrors('file');
    $this->postJson($url, ['file' => $photo()], ['Idempotency-Key' => 'p1'])->assertOk()
        ->assertJsonPath('data.certificate.state', 'sent')->assertJsonPath('data.next.value', 'at_border')->assertJsonPath('data.can_leave', false)
        ->assertJsonPath('data.stages.2.state', 'todo');
    $this->postJson("/api/v1/me/trips/{$trip->tracking_no}/steps", ['step' => 'at_border'])->assertOk()->assertJsonPath('data.stages.2.state', 'skipped');

    // Confirmed while on the road: the stage is there after all.
    giveCertificate($trip, ROW);
    $this->getJson('/api/v1/me/trip')->assertJsonPath('data.certificate.state', 'confirmed')->assertJsonPath('data.stages.2.state', 'done');
    $this->postJson($url, ['file' => $photo()])->assertConflict()->assertJsonPath('reason', 'certificate_done');
    $this->postJson(str_replace('certificate', 'passport', $url), ['file' => $photo()])->assertNotFound();
    $this->actingAs(consentingTrip()->driver->user)->postJson($url, ['file' => $photo()])->assertNotFound();

    // Photos take room: so many in an hour, whatever else the driver does.
    foreach (range(1, 39) as $i) {
        $this->postJson($url)->assertNotFound();
    }
    $this->postJson($url)->assertTooManyRequests();
    $this->getJson('/api/v1/me')->assertOk();
});

it('says on the privacy page that these photos are read outside Iraq too', function (string $locale, string $sentence) {
    $this->refreshApplicationWithLocale($locale);
    $this->get("/{$locale}/legal/privacy")->assertOk()->assertSee($sentence);
})->with([['ar', 'صورة الاستمارة وصورة الإجازة وصورة البوجر وصورة ورقة القبان'], ['en', 'the form, the driving licence, the loading certificate and the weighbridge slip']]);
