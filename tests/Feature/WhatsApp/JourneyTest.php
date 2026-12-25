<?php

/* One driver, start to end, only in the chat: from the first photo to the last dollar. */

use App\Certificates\ConfirmCertificate;
use App\Drivers\ReviewDriver;
use App\Enums\DriverStatus;
use App\Enums\PaymentMethod;
use App\Enums\ShipmentStatus;
use App\Models\Driver;
use App\Models\Load;
use App\Models\Shipment;
use App\Models\ShipmentLocation;
use App\Models\ShipmentPaper;
use App\Models\User;
use App\Shipments\ConfirmDelivery;
use App\Shipments\MoveShipment;
use App\Shipments\Pay\PayDriver;
use App\Support\Origin;
use Illuminate\Support\Facades\Storage;

it('takes a driver from the first photo to the pay', function () {
    $this->travelTo('2027-03-10 09:00:00');
    openWhatsAppBot();
    Storage::fake(ShipmentPaper::DISK);
    $staff = fn (): Origin => Origin::staff(User::factory()->create());
    $load = Load::factory()->open()->create(['product_id' => demoCatalogue()->id, 'loading_from' => now()->addDay()]);

    // Registration, and a person's yes.
    foreach ([fn () => sendsPhoto(), fn () => taps('reg.right'), fn () => taps('reg.carry:all'), fn () => taps('reg.go:both')] as $step) {
        $step();
        botAnswer();
    }
    $driver = Driver::query()->sole();
    expect($driver->status)->toBe(DriverStatus::Submitted);
    app(ReviewDriver::class)->approve($driver, User::factory()->create());
    botAnswer();

    // The load, the loading site, البوجر.
    writes(__('bot.loads.want', ['number' => $load->id]));
    expect(botAnswer()['buttons'])->toContain("load.take:{$load->id}");
    taps("load.take:{$load->id}");
    $trip = Shipment::query()->sole();
    expect(botAnswer()['buttons'])->toContain("trip.at_loading:{$trip->tracking_no}");
    $this->travel(1)->days();
    taps("trip.at_loading:{$trip->tracking_no}");
    expect(botAnswer()['text'])->toContain(__('bot.trip.certificate.wanted'));
    sendsPhoto();
    expect(botAnswer()['buttons'])->toBe(["trip.at_border:{$trip->tracking_no}", "trip.slip:{$trip->tracking_no}", 'human']);
    app(ConfirmCertificate::class)($trip->certificate()->sole(), $staff());
    expect(botAnswer()['text'])->toStartWith(__('bot.trip.loaded'))->and($trip->refresh()->status)->toBe(ShipmentStatus::Loaded);

    // The road.
    foreach (['at_border', 'in_transit', 'arrived'] as $step) {
        $this->travel(5)->hours();
        fromWhatsApp(['type' => 'location', 'location' => ['latitude' => 33.4, 'longitude' => 43.3]], '9647700000001');
        expect(botAnswer()['text'])->toBe(__('bot.trip.located'));
        taps("trip.{$step}:{$trip->tracking_no}");
        expect(botAnswer()['text'])->toStartWith(__('bot.trip.saved'));
    }

    // The receipt, the office, the money.
    sendsPhoto();
    expect(botAnswer()['text'])->toContain(__('bot.trip.delivered', ['number' => $load->id]));
    app(ConfirmDelivery::class)($trip->refresh(), $staff(), 33900, true);
    app(PayDriver::class)($trip->refresh(), (string) $trip->unpaid(), PaymentMethod::Cash, now(), $staff());
    expect(botAnswer()['text'])->toContain('1,250 دولار')->toContain(__('bot.trip.nothing_left'));
    app(MoveShipment::class)($trip->refresh(), ShipmentStatus::Closed, $staff());

    expect($trip->refresh())->status->toBe(ShipmentStatus::Closed)->unpaid()->toBe('0.00')
        ->and($trip->papers()->count())->toBe(2)->and(ShipmentLocation::query()->count())->toBe(3)->and($driver->liveTrip())->toBeNull();
    writes('النقلات');
    expect(botSaid())->toHaveCount(1);
});
