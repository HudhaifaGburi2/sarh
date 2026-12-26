<?php

/*
 * Loads and trips in the drivers' chat: from the link in the group to the arrival, the waiting
 * list, the news staff cause, and the paid messages. Meta is played by a stand-in.
 */

use App\Drivers\ReviewDriver;
use App\Enums\DriverStatus;
use App\Enums\LoadAudience;
use App\Enums\PlaceStatus;
use App\Enums\ShipmentStatus;
use App\Enums\SiteType;
use App\Enums\Source;
use App\Events\PlaceOffered;
use App\Listeners\TellDriverOfLoads;
use App\Loads\AcceptLoad;
use App\Loads\GroupMessage;
use App\Loads\JoinWaitingList;
use App\Loads\LeaveLoad;
use App\Loads\RunLoad;
use App\Models\Driver;
use App\Models\Load;
use App\Models\LoadPlace;
use App\Models\Shipment;
use App\Models\User;
use App\Models\WhatsAppConversation;
use App\Models\WhatsAppMessage;
use App\Shipments\CancelShipment;
use App\Shipments\MoveShipment;
use App\Shipments\StartShipment;
use App\Support\Origin;

const DRIVER_PHONE = '9647700000001';

beforeEach(function () {
    // Daytime in Baghdad (12:00), so offers run from now.
    $this->travelTo('2027-03-10 09:00:00');
    openWhatsAppBot();
});

/** An approved driver for this load whose phone has a chat with the bot. */
function chatting(Load $load, string $phone = DRIVER_PHONE, bool $open = true, array $with = []): Driver
{
    $driver = driverFor($load, $with);
    $driver->user->update(['phone_e164' => '+'.$phone, 'locale' => 'ar']);
    WhatsAppConversation::query()->create(['phone_e164' => '+'.$phone, 'user_id' => $driver->user_id, 'last_inbound_at' => $open ? now()->subHour() : now()->subDays(3)]);

    return $driver;
}

function boss(): Origin
{
    return Origin::staff(User::factory()->create());
}

// Taking a load ------------------------------------------------------------------

it('takes a load from the link in the group and drives it to the customer', function () {
    $load = Load::factory()->open(2)->create();
    $load->loadingSite->update(['contact_phone_e164' => '+9647800000010']);
    $driver = chatting($load);

    writes(__('bot.loads.want', ['number' => $load->id]));
    expect(botAnswer())
        ->text->toContain("نقلة رقم {$load->id}")->toContain('بيجي')->toContain('عمّان')->toContain('1,250 دولار')->toContain('بقي مكانان من 2')
        ->not->toContain($load->loadingSite->name)->not->toContain($load->destination->name)
        ->buttons->toBe(["load.take:{$load->id}", 'load.list', 'human']);

    taps("load.take:{$load->id}");
    $trip = Shipment::query()->sole();
    expect(botAnswer())->text->toStartWith(__('bot.loads.taken'))->toContain($load->loadingSite->name)->toContain("\n+9647800000010\n")
        ->buttons->toBe(["trip.at_loading:{$trip->tracking_no}", "trip.leave:{$trip->tracking_no}", 'human']);
    expect($load->refresh()->trucks_taken)->toBe(1)->and($load->places()->sole()->source)->toBe(Source::WhatsApp);

    taps("trip.at_loading:{$trip->tracking_no}");
    expect(botAnswer())->text->toStartWith(__('bot.trip.saved'))->toContain(__('bot.trip.certificate.wanted'))
        ->buttons->toBe(["trip.leave:{$trip->tracking_no}", "trip.slip:{$trip->tracking_no}", 'human']);

    // The certificate is confirmed: the driver hears it with the next button.
    giveCertificate($trip);
    expect(botAnswer())->text->toStartWith(__('bot.trip.loaded'))->toContain($load->destination->name)->buttons->toBe(["trip.at_border:{$trip->tracking_no}", "trip.slip:{$trip->tracking_no}", 'human']);

    foreach (['at_border' => 'in_transit', 'in_transit' => 'arrived'] as $step => $next) {
        $this->travel(2)->hours();
        taps("trip.{$step}:{$trip->tracking_no}");
        expect(botAnswer())->buttons->toBe(["trip.{$next}:{$trip->tracking_no}", "trip.slip:{$trip->tracking_no}", 'human']);
    }

    taps("trip.arrived:{$trip->tracking_no}");
    expect(botAnswer())->text->toContain(__('bot.trip.receipt'))->buttons->toBe(["trip.unsigned:{$trip->tracking_no}", 'human']);
    app(MoveShipment::class)($trip, ShipmentStatus::Delivered, boss());
    expect(botAnswer())->text->toBe(__('bot.trip.delivered', ['number' => $load->id])."\n".__('bot.trip.receipt_later'));
    expect($trip->events()->where('source', Source::WhatsApp)->count())->toBe(5)->and($driver->liveTrip())->toBeNull();
});

it('lets the driver say that the truck is loaded where no certificate is given', function () {
    $load = Load::factory()->open()->create();
    $load->loadingSite->update(['type' => SiteType::Port]);
    chatting($load);
    taps("load.take:{$load->id}");
    $trip = Shipment::query()->sole();
    botSaid();
    taps("trip.at_loading:{$trip->tracking_no}");
    expect(botAnswer()['buttons'])->toBe(["trip.loaded:{$trip->tracking_no}", "trip.leave:{$trip->tracking_no}", 'human']);
    taps("trip.loaded:{$trip->tracking_no}");
    expect($trip->refresh()->status)->toBe(ShipmentStatus::Loaded)->and(botAnswer()['buttons'])->toBe(["trip.at_border:{$trip->tracking_no}", 'human']);
});

it('understands the number however it is written', function (string $text, bool $understood) {
    $load = Load::factory()->open()->create();
    chatting($load);
    writes(str_replace('N', (string) $load->id, $text));
    expect(str_contains(botAnswer()['text'], "رقم {$load->id}"))->toBe($understood);
})->with([
    ['أريد النقلة N', true], ['نقله N', true], ['نقلة رقم N', true], ['N', true], ['#N', true], ['load N', true],
]);

it('understands a word that begins with any letter', function () {
    Load::factory()->open()->create();
    chatting(Load::factory()->open()->create());
    writes('اكو نقلات؟');
    expect(botAnswer()['text'])->toBe(__('bot.loads.list'));
});

it('reads Arabic digits', function () {
    $load = Load::factory()->open()->create();
    chatting($load);
    writes('نقلة '.strtr((string) $load->id, ['0' => '٠', '1' => '١', '2' => '٢', '3' => '٣', '4' => '٤', '5' => '٥', '6' => '٦', '7' => '٧', '8' => '٨', '9' => '٩']));
    expect(botAnswer()['text'])->toContain("رقم {$load->id}");
});

it('does one thing when Meta delivers a tap twice or the driver taps twice', function () {
    $load = Load::factory()->open()->create();
    chatting($load);
    $tap = ['type' => 'interactive', 'interactive' => ['type' => 'button_reply', 'button_reply' => ['id' => "load.take:{$load->id}", 'title' => '…']]];
    fromWhatsApp($tap, id: 'wamid.same');
    fromWhatsApp($tap, id: 'wamid.same');
    fromWhatsApp($tap, id: 'wamid.other');
    expect(botSaid())->toHaveCount(2)->and(Shipment::query()->count())->toBe(1)->and($load->refresh()->trucks_taken)->toBe(1);
});

it('lists the loads that suit the driver, and shows a single one at once', function () {
    $load = Load::factory()->open()->create();
    $driver = chatting($load);
    writes('هلا');
    expect(botAnswer()['buttons'][0])->toBe("load.take:{$load->id}");

    $other = Load::factory()->open()->create(['product_id' => $load->product_id, 'loading_from' => now()->addDays(6), 'loading_to' => now()->addDays(8)]);
    Load::factory()->open()->create(); // another product
    writes('النقلات');
    $answer = botAnswer();
    expect($answer['buttons'])->toBe(["load.show:{$load->id}", "load.show:{$other->id}"])
        ->and(json_encode($answer['raw'], JSON_UNESCAPED_UNICODE))->not->toContain('1,250');

    taps("load.show:{$other->id}");
    expect(botAnswer()['text'])->toContain("رقم {$other->id}");
    $driver->products()->sync([]);
    taps('load.list');
    expect(botAnswer()['text'])->toBe(__('bot.loads.none'));
});

it('says what stands in the way, and offers the way out', function (Closure $spoil, string $says, array $buttons) {
    $load = Load::factory()->open()->create();
    $driver = chatting($load);
    $spoil($driver, $load);
    $buttons = str_replace('N', (string) $load->id, $buttons);
    writes("نقلة {$load->id}");
    expect(botAnswer())->text->toContain(__($says))->buttons->toBe($buttons);
    // An old "take" button gets the same answer, not a fault.
    taps("load.take:{$load->id}");
    expect(botAnswer())->text->toContain(__($says))->buttons->toBe($buttons);
    expect(Shipment::query()->where('load_id', $load->id)->count())->toBe(0);
})->with([
    'not available' => [fn (Driver $driver) => $driver->update(['is_available' => false]), 'bot.refused.not_available', ['load.available:N', 'load.list', 'human']],
    'another product' => [fn (Driver $driver) => $driver->products()->sync([]), 'bot.refused.wrong_product', ['load.list', 'human']],
    'an old سنوية' => [fn (Driver $driver) => $driver->vehicle->update(['registration_expires_on' => now()->subDay()]), 'logistics.expiry.registration', ['reg.papers', 'load.list', 'human']],
    'closed' => [fn (Driver $driver, Load $load) => app(RunLoad::class)->close($load), 'bot.loads.closed', ['load.list', 'human']],
]);

it('makes the driver available with one tap and goes on', function () {
    $load = Load::factory()->open()->create();
    $driver = chatting($load, with: ['is_available' => false]);
    taps("load.available:{$load->id}");
    expect(botAnswer()['buttons'][0])->toBe("load.take:{$load->id}")->and($driver->refresh()->is_available)->toBeTrue();
});

it('never shows a load meant for others, or one not announced yet', function () {
    $load = Load::factory()->open()->create(['audience' => LoadAudience::Chosen]);
    chatting($load);
    foreach ([$load->id, Load::factory()->create()->id, 999999] as $number) {
        writes("نقلة {$number}");
        expect(botAnswer()['text'])->toBe(__('bot.loads.gone'));
    }
});

// Registering first --------------------------------------------------------------

it('brings a new driver back to the load after the approval', function () {
    $load = Load::factory()->open()->create();
    writes("أريد النقلة {$load->id}");
    expect(botAnswer())->text->toStartWith(__('bot.loads.register_first'))->toContain(__('bot.form'));

    $driver = Driver::factory()->complete(DriverStatus::Submitted)->create();
    $driver->user->update(['phone_e164' => '+'.DRIVER_PHONE, 'locale' => 'ar']);
    $driver->products()->sync([$load->product_id]);
    writes("أريد النقلة {$load->id}");
    expect(botAnswer()['text'])->toBe(__('bot.submitted_wait'));
    taps("load.take:{$load->id}");
    expect(botAnswer()['text'])->toBe(__('bot.submitted_wait'))->and(Shipment::query()->count())->toBe(0);

    app(ReviewDriver::class)->approve($driver->refresh(), User::factory()->create());
    expect(botAnswer()['buttons'])->toBe(["load.show:{$load->id}"]);
    taps("load.show:{$load->id}");
    expect(botAnswer()['buttons'][0])->toBe("load.take:{$load->id}");
});

it('takes a number for the answer to a question about the form', function () {
    $chat = WhatsAppConversation::query()->create(['phone_e164' => '+'.DRIVER_PHONE, 'state' => ['fix' => 'plate_number'], 'last_inbound_at' => now()]);
    writes('12345');
    expect(botAnswer()['text'])->not->toContain(__('bot.loads.gone'))->not->toContain(__('bot.loads.register_first'))
        ->and($chat->refresh()->state['load'] ?? null)->toBeNull();
});

// The waiting list ----------------------------------------------------------------

it('waits, is offered the place that comes free, and takes it', function () {
    $load = Load::factory()->open(1)->create();
    $first = driverFor($load);
    $place = app(AcceptLoad::class)($load, $first, asDriver($first));
    chatting($load);

    writes("نقلة {$load->id}");
    expect(botAnswer())->text->toContain(__('bot.loads.full'))->buttons->toBe(["load.wait:{$load->id}", 'load.list', 'human']);
    taps("load.wait:{$load->id}");
    expect(botAnswer())->text->toContain(__('bot.loads.waiting', ['position' => 1]))->buttons->toBe(["load.leave:{$load->id}", 'load.list', 'human']);

    app(LeaveLoad::class)($place, asDriver($first));
    expect(botAnswer())->text->toStartWith(__('bot.loads.place_free'))->toContain('12:30')->buttons->toBe(["load.take:{$load->id}", "load.leave:{$load->id}"]);
    taps("load.take:{$load->id}");
    expect(botAnswer()['text'])->toStartWith(__('bot.loads.taken'));
});

it('shows a driver who lost the last place how to wait', function () {
    $load = Load::factory()->open(1)->create();
    chatting($load);
    writes("نقلة {$load->id}");
    $other = driverFor($load);
    app(AcceptLoad::class)($load, $other, asDriver($other));
    botSaid();
    taps("load.take:{$load->id}");
    expect(botAnswer())->text->toContain(__('bot.loads.full'))->buttons->toContain("load.wait:{$load->id}");
});

it('offers a place that came free meanwhile only once', function () {
    $load = Load::factory()->open(1)->create();
    chatting($load);
    taps("load.wait:{$load->id}");
    expect(botAnswer()['buttons'])->toBe(["load.take:{$load->id}", "load.leave:{$load->id}"]);
    taps("load.leave:{$load->id}");
    expect(botAnswer()['text'])->toBe(__('bot.loads.left', ['number' => $load->id]))->and($load->places()->sole()->status)->toBe(PlaceStatus::Left);
});

it('uses the template for a closed chat, and says nothing about an offer that is over', function () {
    $load = Load::factory()->open(1)->create();
    $driver = chatting($load, open: false);
    $place = app(JoinWaitingList::class)($load, $driver, asDriver($driver));
    $template = botAnswer()['raw']['template'];
    expect($template['name'])->toBe('load_place_offered')
        ->and(array_column($template['components'][0]['parameters'], 'text'))->toContain((string) $load->id, '12:30')
        ->and($template['components'][1]['parameters'][0]['payload'])->toBe("load.take:{$load->id}");

    // Not worth a paid message.
    $this->travel(31)->minutes();
    app(RunLoad::class)->tick();
    expect(botSaid())->toBe([]);
    app(TellDriverOfLoads::class)->handlePlaceOffered(new PlaceOffered($place->refresh()));
    expect(botSaid())->toBe([]);
});

it('does not wake a driver with an offer made at night', function () {
    $offered = new PlaceOffered(new LoadPlace);
    expect(app(TellDriverOfLoads::class)->withDelay($offered))->toBe(0);
    $this->travelTo('2027-03-10 23:00:00'); // 02:00 in Baghdad
    expect(app(TellDriverOfLoads::class)->withDelay($offered))->toBe(5 * 3600);
});

// Giving up, and staff -------------------------------------------------------------

it('asks before it cancels, and warns when it is late', function () {
    $load = Load::factory()->open()->create(['loading_from' => '2027-03-11']);
    chatting($load);
    taps("load.take:{$load->id}");
    $trip = Shipment::query()->sole();
    botSaid();
    taps("trip.leave:{$trip->tracking_no}");
    expect(botAnswer())->text->toContain(__('bot.trip.late'))->buttons->toBe(["trip.drop:{$trip->tracking_no}", 'menu']);
    taps('menu');
    expect(botAnswer()['text'])->toContain($trip->announcement->loadingSite->name)->and($trip->refresh()->status)->toBe(ShipmentStatus::Assigned);
    taps("trip.drop:{$trip->tracking_no}");
    expect(botAnswer()['text'])->toBe(__('bot.trip.dropped', ['number' => $load->id]))->and($trip->refresh()->status)->toBe(ShipmentStatus::Cancelled);

    // The old buttons of that trip.
    taps("trip.at_loading:{$trip->tracking_no}");
    expect(botAnswer()['buttons'][0])->toBe("load.take:{$load->id}")->and($trip->refresh()->status)->toBe(ShipmentStatus::Cancelled);
});

it('cannot touch another driver\'s trip', function () {
    $load = Load::factory()->open()->create();
    $other = driverFor($load);
    $trip = app(AcceptLoad::class)($load, $other, asDriver($other))->shipment;
    chatting($load);
    foreach (['at_loading', 'leave', 'drop', 'show'] as $action) {
        taps("trip.{$action}:{$trip->tracking_no}");
        expect(botAnswer()['text'])->not->toContain($trip->tracking_no)->not->toContain($load->loadingSite->name);
    }
    expect($trip->refresh()->status)->toBe(ShipmentStatus::Assigned);
});

it('does not cancel or skip steps after loading', function () {
    $load = Load::factory()->open()->create();
    chatting($load);
    taps("load.take:{$load->id}");
    $trip = Shipment::query()->sole();
    taps("trip.arrived:{$trip->tracking_no}");
    expect($trip->refresh()->status)->toBe(ShipmentStatus::Assigned);
    giveCertificate($trip);
    botSaid();
    taps("trip.drop:{$trip->tracking_no}");
    expect(botAnswer()['text'])->toStartWith(__('refusals.too_late'))->and($trip->refresh()->status)->toBe(ShipmentStatus::Loaded);
});

it('tells the driver what staff do with their place', function () {
    $load = Load::factory()->open()->create();
    $driver = chatting($load, open: false);
    $place = app(AcceptLoad::class)($load, $driver, boss());
    expect(botAnswer()['raw']['template']['name'])->toBe('trip_given');
    app(LeaveLoad::class)($place, boss(), 'تأجل التحميل');
    $template = botAnswer()['raw']['template'];
    expect($template['name'])->toBe('trip_cancelled')->and(array_column($template['components'][0]['parameters'], 'text'))->toBe([(string) $load->id, 'تأجل التحميل']);
});

it('tells the driver of a trip planned by hand, given and taken back', function () {
    $load = Load::factory()->create();
    $driver = chatting($load);
    $trip = app(StartShipment::class)->plan([...$load->only(['product_id', 'loading_site_id', 'destination_site_id']), 'planned_kg' => 34000], null, boss());
    app(StartShipment::class)->assign($trip, $driver, boss());
    expect(botAnswer())->text->toStartWith(__('bot.trip.given'))->toContain($trip->tracking_no)->buttons->toBe(["trip.at_loading:{$trip->tracking_no}", 'human']);
    app(CancelShipment::class)($trip->refresh(), boss(), 'تغير الموعد');
    expect(botAnswer()['text'])->toContain('تغير الموعد');
});

it('says nothing to a driver who never wrote to the bot', function () {
    $load = Load::factory()->open()->create();
    app(AcceptLoad::class)($load, driverFor($load), boss());
    $this->travel(3)->hours();
    $this->artisan('whatsapp:loads')->assertSuccessful();
    expect(botSaid())->toBe([]);
});

// Paid messages ---------------------------------------------------------------------

it('tells single drivers only when the group left places, a few for each place', function () {
    botSettings(['announce_per_place' => 2]);
    $load = Load::factory()->open(1)->create();
    foreach (range(1, 5) as $i) {
        chatting($load, '964770000010'.$i, open: $i === 5);
    }

    $this->travel(119)->minutes();
    $this->artisan('whatsapp:loads');
    expect(botSaid())->toBe([]);

    $this->travel(2)->minutes();
    $this->artisan('whatsapp:loads');
    $this->artisan('whatsapp:loads');
    $said = botSaid();
    // The driver whose chat is open first: a reply costs a quarter.
    expect($said)->toHaveCount(2)->and($said[0]['raw']['to'])->toBe('+9647700000105')->and($said[0]['raw']['type'])->toBe('interactive')
        ->and($said[1]['raw']['template']['name'])->toBe('load_new')
        ->and($said[1]['raw']['template']['components'][1]['parameters'][0]['payload'])->toBe("load.show:{$load->id}")
        ->and(json_encode($said[1]['raw'], JSON_UNESCAPED_UNICODE))->not->toContain('1,250')
        ->and(WhatsAppMessage::query()->where('template', 'load_new')->sole()->category)->toBe('marketing');

    $this->travel(2)->hours();
    $this->artisan('whatsapp:loads');
    expect(botSaid())->toHaveCount(2);
    app(RunLoad::class)->close($load);
    $this->travel(2)->hours();
    $this->artisan('whatsapp:loads');
    expect(botSaid())->toBe([]);
});

it('sends no paid messages to those it must not', function (Closure $spoil) {
    $load = Load::factory()->open()->create();
    $driver = chatting($load, open: false);
    $this->travel(3)->hours();
    $spoil($driver, $load);
    $this->artisan('whatsapp:loads');
    expect(botSaid())->toBe([]);
})->with([
    'stopped new loads' => [fn () => WhatsAppConversation::query()->update(['loads_opt_out_at' => now()])],
    'not available' => [fn (Driver $driver) => $driver->update(['is_available' => false])],
    'other countries' => [fn (Driver $driver, Load $load) => $load->destination->update(['country_iso3' => 'LBN'])],
    'already gave it up' => [fn (Driver $driver, Load $load) => $load->places()->create(['driver_id' => $driver->id, 'vehicle_id' => $driver->vehicle_id, 'status' => PlaceStatus::Left, 'source' => Source::App, 'ended_at' => now()])],
    'at night' => [fn () => test()->travelTo('2027-03-10 20:00:00')],
    'switched off' => [fn () => botSettings(['announce' => false])],
    'the monthly limit' => [fn () => botSettings(['announce_monthly_limit' => 0])],
]);

it('makes one round after a night, not all those it slept through', function () {
    botSettings(['announce_per_place' => 1]);
    $load = Load::factory()->open(1)->create();
    chatting($load);
    chatting($load, '9647700000002');
    $this->travelTo('2027-03-11 05:00:00');
    $this->artisan('whatsapp:loads');
    $this->travel(5)->minutes();
    $this->artisan('whatsapp:loads');
    expect(botSaid())->toHaveCount(1);
});

it('tells drivers chosen by name at once', function () {
    $load = Load::factory()->open()->create(['audience' => LoadAudience::Chosen]);
    $driver = chatting($load);
    chatting($load, '9647700000002');
    $load->chosenDrivers()->attach($driver);
    $this->artisan('whatsapp:loads');
    expect(botAnswer()['raw']['to'])->toBe('+'.DRIVER_PHONE);
});

it('stops and starts new loads', function (Closure $stop) {
    chatting(Load::factory()->open()->create());
    $stop();
    expect(botAnswer()['buttons'])->toBe(['load.news', 'load.list'])->and(WhatsAppConversation::query()->sole()->loads_opt_out_at)->not->toBeNull();
    taps('load.news');
    expect(botAnswer()['text'])->toBe(__('bot.loads.news_on'))->and(WhatsAppConversation::query()->sole()->loads_opt_out_at)->toBeNull();
})->with(['the button' => [fn () => taps('load.quiet')], 'the word' => [fn () => writes('وقف')]]);

it('reminds once, the day before loading', function () {
    $load = Load::factory()->open()->create(['loading_from' => '2027-03-12', 'loading_to' => '2027-03-13']);
    $driver = chatting($load, open: false);
    app(AcceptLoad::class)($load, $driver, asDriver($driver));
    $this->artisan('whatsapp:remind');
    expect(botSaid())->toBe([]);
    $this->travelTo('2027-03-11 14:00:00');
    $this->artisan('whatsapp:remind');
    $this->artisan('whatsapp:remind');
    expect(botAnswer()['raw']['template']['name'])->toBe('trip_loading_tomorrow');
});

it('sends the group to the bot once its number is known', function () {
    $load = Load::factory()->open()->create();
    expect(GroupMessage::for($load))->toEndWith(GroupMessage::url($load));
    botSettings(['bot_phone_e164' => '+9647800000007']);
    expect(GroupMessage::for($load))->toContain('https://wa.me/9647800000007?text='.rawurlencode("أريد النقلة {$load->id}"));
    config(['sarh.features.whatsapp_bot' => false]);
    expect(GroupMessage::for($load))->toEndWith(GroupMessage::url($load));
});

it('answers in English too', function () {
    $load = Load::factory()->open()->create();
    chatting($load)->user->update(['locale' => 'en']);
    writes("load {$load->id}");
    expect(botAnswer()['text'])->toContain("Load {$load->id}")->toContain('Your pay');
});

it('knows the language of an account made in the app from the first message', function () {
    $load = Load::factory()->open()->create();
    driverFor($load)->user->update(['phone_e164' => '+'.DRIVER_PHONE, 'locale' => 'en']);
    writes("load {$load->id}");
    expect(botAnswer()['text'])->toContain('Your pay');
});

// News for those who only waited, long lists, nights ----------------------------------

it('tells a waiting driver that the load is over, not that their trip is', function (Closure $end, string $says) {
    $load = Load::factory()->open(1)->create();
    app(AcceptLoad::class)($load, $first = driverFor($load), asDriver($first));
    $driver = chatting($load);
    app(JoinWaitingList::class)($load->refresh(), $driver, asDriver($driver));
    botSaid();
    $end($load->refresh());
    expect(botAnswer())->text->toBe(__("bot.loads.{$says}", ['number' => $load->id, 'reason' => __('bot.trip.no_reason')]))->buttons->toBe(['load.list', 'human']);
})->with([
    'closed' => [fn (Load $load) => app(RunLoad::class)->close($load), 'ended'],
    'cancelled' => [fn (Load $load) => app(RunLoad::class)->cancel($load, boss(), 'تأجل'), 'called_off'],
    'taken off the list' => [fn (Load $load) => app(LeaveLoad::class)($load->places()->where('status', PlaceStatus::Waiting)->sole(), boss()), 'removed'],
]);

it('spends no paid message on a driver who only waited', function () {
    $load = Load::factory()->open(1)->create();
    app(AcceptLoad::class)($load, $first = driverFor($load), asDriver($first));
    $driver = chatting($load, open: false);
    app(JoinWaitingList::class)($load->refresh(), $driver, asDriver($driver));
    app(RunLoad::class)->cancel($load->refresh(), boss(), 'تأجل');
    expect(botSaid())->toBe([]);
});

it('answers at once a driver who asks to wait at night and finds a free place', function () {
    $load = Load::factory()->open()->create(['loading_from' => '2027-03-15', 'loading_to' => '2027-03-20']);
    chatting($load);
    $this->travelTo('2027-03-10 21:00:00');
    taps("load.wait:{$load->id}");
    expect(botSaid()[0]['buttons'])->toContain("load.take:{$load->id}");
});

it('leads to every load, ten rows at a time', function () {
    $loads = Load::factory()->open()->count(12)->create();
    $driver = chatting($loads[0]);
    $driver->products()->syncWithoutDetaching($loads->pluck('product_id'));
    writes('اكو شغل؟');
    expect($first = botAnswer())->buttons->toHaveCount(10)->and($first['buttons'][9])->toBe('load.list:2');
    taps('load.list:2');
    expect($second = botAnswer())->buttons->toHaveCount(4)->and($second['buttons'][3])->toBe('load.list:1');
    expect(array_unique([...array_slice($first['buttons'], 0, 9), ...array_slice($second['buttons'], 0, 3)]))->toHaveCount(12);
    taps('load.list:9');
    expect(botAnswer()['buttons'])->toBe($first['buttons']);
});

it('says in the list that a place is kept for the driver', function () {
    $load = Load::factory()->open()->create();
    $driver = chatting($load);
    $driver->products()->syncWithoutDetaching(Load::factory()->open()->create()->product_id);
    $load->places()->create(['driver_id' => $driver->id, 'vehicle_id' => $driver->vehicle_id, 'status' => PlaceStatus::Offered, 'source' => Source::App, 'offer_expires_at' => now()->addMinutes(30)]);
    writes('نقلات');
    $rows = botAnswer()['raw']['interactive']['action']['sections'][0]['rows'];
    expect($rows[0])->id->toBe("load.show:{$load->id}")->description->toStartWith(__('bot.loads.held_short'));
});

it('puts the way to stop them on a new load nobody asked for', function () {
    $load = Load::factory()->open()->create();
    chatting($load);
    $this->travel(3)->hours();
    $this->artisan('whatsapp:loads');
    expect(botAnswer()['buttons'])->toBe(["load.take:{$load->id}", 'load.list', 'load.quiet']);
});

it('shows the trip however often the driver writes something else', function () {
    $load = Load::factory()->open()->create();
    chatting($load);
    taps("load.take:{$load->id}");
    foreach (range(1, 5) as $i) {
        writes('ها');
    }
    expect(array_filter(array_column(botSaid(), 'text'), fn (string $text): bool => str_contains($text, __('bot.help.unclear'))))->toBe([]);
});
