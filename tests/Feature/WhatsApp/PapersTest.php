<?php

/*
 * The photos of a trip's two papers, the truck's place and the pay in the drivers' chat. Meta is
 * played by a stand-in, and so is the service that reads البوجر.
 */

use App\Enums\DriverDocument;
use App\Enums\DriverStatus;
use App\Enums\PaymentMethod;
use App\Enums\ShipmentPaperKind;
use App\Enums\ShipmentStatus;
use App\Enums\SiteType;
use App\Enums\Source;
use App\Models\Driver;
use App\Models\Organization;
use App\Models\Shipment;
use App\Models\ShipmentLocation;
use App\Models\ShipmentPaper;
use App\Models\User;
use App\Models\WhatsAppConversation;
use App\Shipments\MoveShipment;
use App\Shipments\Pay\PayDriver;
use App\Support\Origin;
use App\WhatsApp\Template;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->travelTo('2027-03-10 09:00:00');
    $this->reader = openWhatsAppBot();
    Storage::fake(ShipmentPaper::DISK);
});

/** A trip at this step whose driver has a chat with the bot. */
function tripInChat(ShipmentStatus $status, bool $open = true, array $with = []): Shipment
{
    $driver = Driver::factory()->complete(DriverStatus::Approved)->create(['reading_consent_at' => now()]);
    $driver->user->update(['phone_e164' => '+9647700000001', 'locale' => 'ar']);
    WhatsAppConversation::query()->create(['phone_e164' => '+9647700000001', 'user_id' => $driver->user_id, 'last_inbound_at' => $open ? now()->subHour() : now()->subDays(3)]);

    return Shipment::factory()->driven($status, $driver)->create($with);
}

function sendsPlace(): void
{
    fromWhatsApp(['type' => 'location', 'location' => ['latitude' => 33.4, 'longitude' => 43.3]], '9647700000001');
}

function pays(Shipment $trip, string $amount): void
{
    app(PayDriver::class)($trip->refresh(), $amount, PaymentMethod::Cash, now(), Origin::staff(User::factory()->create()));
}

// بوجر ----------------------------------------------------------------------------

it('takes the photo of the certificate and lets the driver go at once', function () {
    $trip = tripInChat(ShipmentStatus::AtLoading);
    sendsPhoto();

    expect(botAnswer())->text->toStartWith(__('bot.trip.photo_saved'))->toContain(__('bot.trip.certificate.sent'))->toContain($trip->destination->name)
        ->buttons->toBe(["trip.at_border:{$trip->tracking_no}", "trip.slip:{$trip->tracking_no}", 'human']);
    expect($trip->papers()->sole())->kind->toBe(ShipmentPaperKind::Certificate)->source->toBe(Source::WhatsApp)
        ->and($trip->certificate()->sole()->certificate_no)->not->toBeEmpty();
});

it('asks for the photo again when it shows something else, and believes the second one', function () {
    $trip = tripInChat(ShipmentStatus::AtLoading);
    $this->reader->found = false;
    sendsPhoto();
    $said = botSaid();
    expect(collect($said)->last()['text'])->toContain(__('bot.trip.certificate.again'))
        ->and($trip->papers()->count())->toBe(1);

    sendsPhoto();
    expect(collect(botSaid())->last())->text->toContain(__('bot.trip.certificate.sent'))->buttons->toContain("trip.at_border:{$trip->tracking_no}");
});

it('asks what a photo is when the trip does not wait for one', function () {
    $trip = tripInChat(ShipmentStatus::Assigned);
    sendsPhoto();
    expect(botAnswer())->text->toBe(__('bot.trip.which_photo'))->buttons->toBe(["trip.certificate:{$trip->tracking_no}:".photoKey(), 'reg.papers:'.photoKey()]);
    expect(ShipmentPaper::query()->count())->toBe(0);

    // They photographed it at the loading place, so they are there.
    taps("trip.certificate:{$trip->tracking_no}:".photoKey());
    expect(botAnswer()['text'])->toStartWith(__('bot.trip.photo_saved'));
    expect($trip->refresh()->status)->toBe(ShipmentStatus::AtLoading)->and($trip->papers()->count())->toBe(1);

    // The old button again: nothing is sent twice.
    taps("trip.certificate:{$trip->tracking_no}:".photoKey());
    expect($trip->papers()->count())->toBe(1);
});

it('leaves a photo of their own papers to the registration', function () {
    $trip = tripInChat(ShipmentStatus::Assigned);
    sendsPhoto();
    botSaid();
    taps('reg.papers:'.photoKey());
    expect(botAnswer()['buttons'])->toContain('reg.paper:passport:'.photoKey())->and($trip->papers()->count())->toBe(0)->and($trip->refresh()->status)->toBe(ShipmentStatus::Assigned);
});

it('asks when the trip waits for a photo and the driver has just named a paper', function () {
    $trip = tripInChat(ShipmentStatus::Assigned);
    taps('reg.paper:national_id_front');
    app(MoveShipment::class)($trip, ShipmentStatus::AtLoading, Origin::staff(User::factory()->create()));
    botSaid();

    sendsPhoto();
    expect(botAnswer()['buttons'])->toBe(["trip.certificate:{$trip->tracking_no}:".photoKey(), "trip.weigh_slip:{$trip->tracking_no}:".photoKey(), 'reg.papers:'.photoKey()]);
    taps("trip.certificate:{$trip->tracking_no}:".photoKey());
    expect($trip->papers()->sole()->kind)->toBe(ShipmentPaperKind::Certificate);
});

it('takes the certificate at once when the paper was named long ago', function () {
    $trip = tripInChat(ShipmentStatus::AtLoading);
    taps('reg.paper:national_id_front');
    $this->travel(2)->hours();
    botSaid();
    sendsPhoto();
    expect(botAnswer()['text'])->toStartWith(__('bot.trip.photo_saved'))->and($trip->papers()->sole()->kind)->toBe(ShipmentPaperKind::Certificate);
});

it('takes the driver\'s copy when the certificate came from the manufacturer', function () {
    $trip = tripInChat(ShipmentStatus::AtLoading);
    giveCertificate($trip);
    expect(botAnswer()['text'])->toContain(__('bot.trip.certificate.optional'));
    sendsPhoto();
    expect(botAnswer()['text'])->toStartWith(__('bot.trip.photo_saved'))->and($trip->papers()->sole()->kind)->toBe(ShipmentPaperKind::Certificate);
});

it('goes back to the trip after a photo of their own papers', function () {
    $trip = tripInChat(ShipmentStatus::Assigned);
    taps('reg.paper:passport');
    botSaid();
    sendsPhoto();
    expect(botAnswer())->text->toBe(__('bot.paper_saved', ['paper' => DriverDocument::Passport->getLabel()]))->buttons->toBe(["trip.show:{$trip->tracking_no}", 'reg.papers']);
});

it('keeps the photo when Meta is busy, so that the same tap works later', function () {
    $trip = tripInChat(ShipmentStatus::Assigned);
    sendsPhoto();
    $isBusy = true;
    Http::swap(new Factory);
    Http::fake([
        'graph.facebook.com/*/messages' => Http::response(['messages' => [['id' => 'wamid.out.1']]]),
        'graph.facebook.com/*/photo-*' => function () use (&$isBusy) {
            return $isBusy ? Http::response(['error' => ['code' => 130429]], 429) : Http::response(['url' => 'https://lookaside.fbsbx.com/photo', 'file_size' => 1000]);
        },
        'lookaside.fbsbx.com/*' => fn () => Http::response((string) UploadedFile::fake()->image('paper.jpg', 900, 1200)->getContent()),
    ]);
    rescue(fn () => taps("trip.certificate:{$trip->tracking_no}:".photoKey()), report: false);
    expect($trip->papers()->count())->toBe(0);

    $isBusy = false;
    taps("trip.certificate:{$trip->tracking_no}:".photoKey());
    expect($trip->papers()->count())->toBe(1);
});

it('asks for no certificate where the site gives none', function () {
    $trip = tripInChat(ShipmentStatus::AtLoading);
    $trip->loadingSite->update(['type' => SiteType::Port]);
    writes('شنو');
    expect(botSaid()[0]['text'])->not->toContain(__('bot.trip.certificate.wanted'));
    sendsPhoto();
    expect($trip->papers()->count())->toBe(0);
});

it('says so when the photo cannot be used', function () {
    $trip = tripInChat(ShipmentStatus::AtLoading);
    Http::swap(new Factory);
    Http::fake([
        'graph.facebook.com/*/messages' => Http::response(['messages' => [['id' => 'wamid.out.1']]]),
        'graph.facebook.com/*/photo-*' => Http::response(['url' => 'https://lookaside.fbsbx.com/photo', 'file_size' => 1000]),
        'lookaside.fbsbx.com/*' => Http::response('not a photo'),
    ]);
    sendsPhoto();
    expect(botAnswer()['text'])->toBe(__('bot.photo_again'))->and($trip->papers()->count())->toBe(0);
});

// Delivery ------------------------------------------------------------------------

it('ends the trip with the photo of the receipt', function () {
    $trip = tripInChat(ShipmentStatus::Arrived);
    sendsPhoto();
    expect(botAnswer()['text'])->toBe(__('bot.trip.photo_saved')."\n\n".__('bot.trip.delivered', ['number' => $trip->tracking_no]));
    expect($trip->refresh()->status)->toBe(ShipmentStatus::Delivered)->and($trip->papers()->sole()->kind)->toBe(ShipmentPaperKind::Receipt);
});

it('ends the trip without a receipt and still takes the photo later', function () {
    $trip = tripInChat(ShipmentStatus::Arrived);
    taps("trip.unsigned:{$trip->tracking_no}");
    expect(botAnswer())->text->toBe(__('bot.trip.unsigned'))->buttons->toBe(["trip.delivered:{$trip->tracking_no}", 'menu']);
    expect($trip->refresh()->status)->toBe(ShipmentStatus::Arrived);
    taps("trip.delivered:{$trip->tracking_no}");
    expect(botAnswer()['text'])->toContain(__('bot.trip.receipt_later'))->and($trip->refresh()->status)->toBe(ShipmentStatus::Delivered);

    $this->travel(2)->days();
    sendsPhoto();
    expect(botAnswer()['buttons'])->toBe(["trip.receipt:{$trip->tracking_no}:".photoKey(), 'reg.papers:'.photoKey()]);
    taps("trip.receipt:{$trip->tracking_no}:".photoKey());
    expect(botAnswer()['text'])->toStartWith(__('bot.trip.photo_saved'))->not->toContain(__('bot.trip.receipt_later'));
    expect($trip->papers()->sole()->kind)->toBe(ShipmentPaperKind::Receipt);
});

it('stops asking for a receipt two weeks after the delivery', function () {
    $trip = tripInChat(ShipmentStatus::Arrived);
    taps("trip.delivered:{$trip->tracking_no}");
    $this->travel(15)->days();
    botSaid();
    sendsPhoto();
    expect(botSaid()[0]['buttons'])->not->toContain("trip.receipt:{$trip->tracking_no}:".photoKey());
});

// The truck's place ---------------------------------------------------------------

it('keeps the place of a truck on the road, and no other', function () {
    $trip = tripInChat(ShipmentStatus::Assigned);
    sendsPlace();
    expect(ShipmentLocation::query()->count())->toBe(0);

    app(MoveShipment::class)($trip, ShipmentStatus::AtLoading, Origin::staff(User::factory()->create()));
    botSaid();
    sendsPlace();
    expect(botAnswer()['text'])->toBe(__('bot.trip.located'))
        ->and(ShipmentLocation::query()->sole())->source->toBe(Source::WhatsApp)->shipment_id->toBe($trip->id);
});

// Pay -----------------------------------------------------------------------------

it('tells the driver what was paid and what is left', function () {
    $trip = tripInChat(ShipmentStatus::Delivered, with: ['driver_fee' => '1250.00', 'driver_fee_currency' => 'USD']);
    pays($trip, '1000.00');
    expect(botAnswer()['text'])->toContain('1,000 دولار')->toContain('المتبقي: 250 دولار');
    pays($trip, '250.00');
    expect(botAnswer()['text'])->toContain('المتبقي: لا شيء');
});

it('names nothing as left when it pays for a trip that was cancelled', function () {
    $trip = tripInChat(ShipmentStatus::Cancelled, with: ['driver_fee' => '1250.00', 'driver_fee_currency' => 'USD']);
    pays($trip, '250.00');
    expect(botAnswer()['text'])->toContain('المتبقي: لا شيء');
});

it('uses the paid message when the chat is closed', function () {
    $trip = tripInChat(ShipmentStatus::Delivered, open: false, with: ['driver_fee' => '1250.00', 'driver_fee_currency' => 'USD']);
    pays($trip, '1250.00');
    expect(botAnswer()['raw']['template']['name'])->toBe(Template::DriverPaid->value);
});

it('says nothing to the driver of a company truck: the money went to the company', function () {
    $trip = tripInChat(ShipmentStatus::Delivered, with: ['driver_fee' => '1250.00', 'driver_fee_currency' => 'USD', 'carrier_id' => Organization::factory()->carrier()]);
    pays($trip, '1250.00');
    expect(botSaid())->toBe([]);
});

// Reminders -----------------------------------------------------------------------

it('reminds once of a paper that is missing since yesterday', function (ShipmentStatus $status, string $paper) {
    $trip = tripInChat(ShipmentStatus::Assigned, open: false);
    $staff = Origin::staff(User::factory()->create());
    app(MoveShipment::class)($trip, ShipmentStatus::AtLoading, $staff);

    if ($status === ShipmentStatus::Arrived) {
        giveCertificate($trip->refresh());
        app(MoveShipment::class)($trip->refresh(), $status, $staff);
    }

    botSaid();
    $this->artisan('whatsapp:remind')->assertSuccessful();
    expect(botSaid())->toBe([]);

    $this->travel(25)->hours();
    $this->artisan('whatsapp:remind')->assertSuccessful();
    $this->artisan('whatsapp:remind')->assertSuccessful();
    $template = botAnswer()['raw']['template'];
    expect($template['name'])->toBe(Template::TripWaiting->value)
        ->and($template['components'][0]['parameters'][1]['text'])->toBe(__("bot.trip.papers.{$paper}"));
})->with([[ShipmentStatus::AtLoading, 'certificate'], [ShipmentStatus::Arrived, 'receipt']]);

// القبان --------------------------------------------------------------------------

it('takes the slip of the scale after the certificate, without holding up the trip', function () {
    $trip = tripInChat(ShipmentStatus::AtLoading);
    sendsPhoto();
    expect(botAnswer())->text->toContain(__('bot.trip.weigh_slip'))->buttons->toBe(["trip.at_border:{$trip->tracking_no}", "trip.slip:{$trip->tracking_no}", 'human']);

    // Sent without a word: we ask, with the slip first.
    sendsPhoto(photo: 'photo-2');
    expect(botAnswer())->text->toBe(__('bot.trip.which_photo'))->buttons->toBe([
        "trip.weigh_slip:{$trip->tracking_no}:".photoKey('photo-2'), "trip.certificate:{$trip->tracking_no}:".photoKey('photo-2'), 'reg.papers:'.photoKey('photo-2'),
    ]);
    taps("trip.weigh_slip:{$trip->tracking_no}:".photoKey('photo-2'));
    expect(botAnswer())->text->toStartWith(__('bot.trip.photo_saved'))->not->toContain(__('bot.trip.weigh_slip'))
        ->buttons->toBe(["trip.at_border:{$trip->tracking_no}", 'human']);
    expect($trip->papers()->pluck('kind')->all())->toEqualCanonicalizing([ShipmentPaperKind::Certificate, ShipmentPaperKind::WeighSlip]);
});

it('takes the slip first when the driver says so', function () {
    $trip = tripInChat(ShipmentStatus::AtLoading);
    taps("trip.slip:{$trip->tracking_no}");
    expect(botAnswer())->text->toBe(__('bot.trip.weigh_slip_send'));
    sendsPhoto();
    expect(botAnswer())->text->toStartWith(__('bot.trip.photo_saved'))->toContain(__('bot.trip.certificate.wanted'))
        ->and($trip->papers()->sole()->kind)->toBe(ShipmentPaperKind::WeighSlip);

    // The next photo is the certificate again. The old button asks for nothing more.
    sendsPhoto(photo: 'photo-2');
    botSaid();
    expect($trip->papers()->where('kind', ShipmentPaperKind::Certificate)->count())->toBe(1);
    taps("trip.slip:{$trip->tracking_no}");
    expect(botAnswer())->text->not->toBe(__('bot.trip.weigh_slip_send'));
});

it('offers the slip when a photo was not the certificate', function () {
    $trip = tripInChat(ShipmentStatus::AtLoading);
    $this->reader->found = false;
    sendsPhoto();
    expect(collect(botSaid())->last())->text->toContain(__('bot.trip.certificate.again'))->buttons->toContain("trip.slip:{$trip->tracking_no}");
});
