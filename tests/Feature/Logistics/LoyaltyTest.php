<?php

use App\Enums\DriverStatus;
use App\Enums\LoadAudience;
use App\Enums\PlaceStatus;
use App\Enums\PointReason;
use App\Enums\Refusal;
use App\Enums\RewardStatus;
use App\Enums\ShipmentPaperKind;
use App\Enums\ShipmentStatus;
use App\Enums\Source;
use App\Events\ShipmentMoved;
use App\Jobs\TellDriversOfLoad;
use App\Listeners\CountPoints;
use App\Loads\AcceptLoad;
use App\Loads\LeaveLoad;
use App\Loads\RunLoad;
use App\Loyalty\AwardTrip;
use App\Loyalty\ChooseReward;
use App\Loyalty\CorrectPoints;
use App\Loyalty\Invitations;
use App\Loyalty\Points;
use App\Loyalty\Program;
use App\Loyalty\SettleReward;
use App\Models\Driver;
use App\Models\Load;
use App\Models\LoadPlace;
use App\Models\LoyaltyEntry;
use App\Models\LoyaltyRequest;
use App\Models\LoyaltyReward;
use App\Models\Organization;
use App\Models\Shipment;
use App\Models\ShipmentPaper;
use App\Models\Site;
use App\Models\User;
use App\Shipments\ConfirmDelivery;
use App\Shipments\MoveShipment;
use App\Shipments\Papers\SendPaper;
use App\Shipments\TripRules;
use App\Support\Origin;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

/** A trip driven to its end the way it really happens, up to the office's last press. */
function finishedTrip(Driver $driver, array $with = [], ?int $received = 34000, ?bool $seals = true, bool $receipt = true): Shipment
{
    $office = Origin::staff(User::factory()->create());
    $trip = Shipment::factory()->driven(ShipmentStatus::AtLoading, $driver)->create($with);
    giveCertificate($trip, ['number' => 'LOYAL-'.$trip->id]);
    $move = app(MoveShipment::class);
    for ($trip->refresh(); $step = TripRules::next($trip); $trip->refresh()) {
        $move($trip, $step, asDriver($driver));
    }
    $receipt ? app(SendPaper::class)($trip, ShipmentPaperKind::Receipt, UploadedFile::fake()->image('receipt.jpg', 900, 1200), asDriver($driver))
        : $move($trip, ShipmentStatus::Delivered, asDriver($driver));
    app(ConfirmDelivery::class)($trip->refresh(), $office, $received, $seals);

    return $move($trip, ShipmentStatus::Closed, $office)->refresh();
}

function member(array $with = []): Driver
{
    return Driver::factory()->complete(DriverStatus::Approved)->create($with)->load('user');
}

/** A place this driver had on an earlier load. */
function endedPlace(Driver $driver, int $daysAgo, PlaceStatus $as = PlaceStatus::Left, bool $isLate = true): LoadPlace
{
    return Load::factory()->create()->places()->create([
        'driver_id' => $driver->id, 'vehicle_id' => $driver->vehicle_id, 'status' => $as, 'source' => Source::App, 'is_late' => $isLate, 'ended_at' => now()->subDays($daysAgo),
    ]);
}

/** @return array<string, int> by reason */
function pointsOf(Driver $driver): array
{
    return $driver->loyaltyEntries()->get()->mapWithKeys(fn (LoyaltyEntry $line): array => [$line->reason->value => $line->points])->all();
}

beforeEach(function (): void {
    config(['sarh.features.driver_app' => true]);
    Storage::fake(ShipmentPaper::DISK);
    fakePaperReader();
    $this->travelTo('2027-03-10 09:00:00');
});

it('counts the points of a trip once, when the office closes it, also before the program opens', function () {
    $driver = member();
    $trip = finishedTrip($driver);
    expect(pointsOf($driver))->toBe(['trip_abroad' => 20, 'clean_trip' => 5])->and(Points::of($driver))->toBe(25)
        // Nobody speaks of a program that is not open.
        ->and($driver->user->notifications()->get()->pluck('data.kind')->intersect(['points', 'level_up'])->all())->toBe([]);

    app(AwardTrip::class)($trip);
    $this->artisan('loyalty:count')->assertSuccessful();
    expect(Points::of($driver))->toBe(25);

    // A mistake is put right with a new line.
    $line = $driver->loyaltyEntries()->first();
    expect(fn () => $line->update(['points' => 500]))->toThrow(LogicException::class)->and(fn () => $line->delete())->toThrow(LogicException::class);
});

it('gives nothing before the trip is closed, and catches up when the queue was down', function () {
    $driver = member();
    $trip = Shipment::factory()->driven(ShipmentStatus::Delivered, $driver)->create();
    app(AwardTrip::class)($trip);
    expect(pointsOf($driver))->toBe([]);

    $trip->update(['status' => ShipmentStatus::Closed, 'closed_at' => now()]);
    Shipment::factory()->create(['status' => ShipmentStatus::Closed, 'closed_at' => now()]);
    $this->artisan('loyalty:count')->assertSuccessful();
    expect(pointsOf($driver))->toBe(['trip_abroad' => 20])->and(LoyaltyEntry::query()->count())->toBe(1);
});

it('listens only for closed trips', function () {
    $trip = Shipment::factory()->driven(ShipmentStatus::Closed, member())->create();
    $event = fn (ShipmentStatus $to) => new ShipmentMoved($trip, $trip->events()->make(['to_status' => $to]));
    expect(app(CountPoints::class)->shouldQueue($event(ShipmentStatus::Delivered)))->toBeFalse()
        ->and(app(CountPoints::class)->shouldQueue($event(ShipmentStatus::Closed)))->toBeTrue();
});

it('gives less for a trip at home, and the clean points only when all is right', function (array $facts, array $points) {
    $driver = member();
    finishedTrip($driver, ['destination_site_id' => Site::factory()->create(['country_iso3' => 'IRQ'])->id], ...$facts);
    expect(pointsOf($driver))->toBe($points);
})->with([
    'clean' => [[], ['trip_home' => 10, 'clean_trip' => 5]],
    'a little short, as allowed' => [['received' => 33900], ['trip_home' => 10, 'clean_trip' => 5]],
    'too short' => [['received' => 33000], ['trip_home' => 10]],
    'a broken seal' => [['seals' => false], ['trip_home' => 10]],
    'no weight' => [['received' => null], ['trip_home' => 10]],
    'no photo of the receipt' => [['receipt' => false], ['trip_home' => 10]],
]);

it('gives the Eid points when the truck was on the road on one of the days', function (string $from, string $to, bool $earned) {
    loyaltyProgram(false, ['holidays' => [['name' => 'عيد الفطر', 'from' => $from, 'to' => $to]]]);
    $driver = member();
    finishedTrip($driver);
    expect(isset(pointsOf($driver)['holiday_trip']))->toBe($earned);
})->with([['2027-03-09', '2027-03-12', true], ['2027-03-10', '2027-03-10', true], ['2027-03-11', '2027-03-13', false], ['2027-03-07', '2027-03-09', false]]);

it('gives the points to who drove, also in a company\'s truck', function () {
    $company = Organization::factory()->carrier()->create();
    $driver = member(['organization_id' => $company->id]);
    $trip = finishedTrip($driver);
    expect($trip->carrier_id)->toBe($company->id)->and(Points::of($driver))->toBe(25);
});

it('uses the points of the day, and keeps the old lines when the owner changes them', function () {
    $driver = member();
    finishedTrip($driver);
    loyaltyProgram(true, ['points' => ['trip_home' => 1, 'trip_abroad' => 2, 'clean_trip' => 0, 'holiday_trip' => 0, 'invite' => 0]]);
    finishedTrip($driver);
    expect($driver->loyaltyEntries()->pluck('points')->all())->toBe([20, 5, 2]);
});

it('sets the level by the trips of the last 12 months', function () {
    $program = app(Program::class);
    $driver = member();
    expect($program->standing($driver)->level->name('ar'))->toBe('برونزي')->and($program->standing($driver)->tripsLeft())->toBe(6);

    pastTrips($driver, 5);
    pastTrips($driver, 20, 13);
    Shipment::factory()->driven(ShipmentStatus::Cancelled, $driver)->create();
    expect($program->standing($driver)->trips)->toBe(5)->and($program->standing($driver)->level->number)->toBe(1);

    pastTrips($driver, 1);
    $silver = $program->standing($driver);
    expect($silver->level->name('en'))->toBe('Silver')->and($silver->next->name('en'))->toBe('Gold')->and($silver->level->gains('en'))->toBe(['You can take new loads 10 minutes before others']);

    pastTrips($driver, 24);
    $top = $program->standing($driver);
    expect($top->level->number)->toBe(4)->and($top->next)->toBeNull()->and($top->tripsLeft())->toBe(0)->and($top->level->gains('ar')[0])->toContain('30 دقيقة');
});

it('tells the driver of the points and of a new level, once the program is open', function () {
    loyaltyProgram();
    $driver = member();
    pastTrips($driver, 5);
    finishedTrip($driver);

    $news = $driver->user->notifications()->get()->pluck('data')->keyBy('kind');
    expect($news['points']['words']['ar'])->toBe(['title' => 'أضفنا لك 25 نقطة', 'text' => 'نقلة إلى خارج العراق، تسليم سليم. رصيدك الآن 25 نقطة.'])
        ->and($news['points']['link'])->toBe('#points')->and($news['points']['words']['en']['title'])->toBe('You earned 25 points')
        ->and($news['level_up']['words']['en']['title'])->toBe('You reached the level Silver');

    finishedTrip($driver);
    expect($driver->user->notifications()->get()->pluck('data.kind')->countBy()->only(['points', 'level_up'])->all())->toEqual(['points' => 2, 'level_up' => 1]);
});

// ---- Invitations

it('thanks a driver for the one they brought, at that driver\'s first closed trip', function () {
    loyaltyProgram();
    $inviter = member(['full_name' => 'صاحب الدعوة']);
    $link = $this->actingAs($inviter->user)->getJson('/api/v1/me/loyalty')->assertOk()->json('data.invite.link');
    expect($link)->toBe(url('/driver').'?from='.$inviter->refresh()->invite_code)->and(Invitations::link($inviter))->toBe($link);
    $this->postJson('/api/v1/auth/logout')->assertNoContent();

    openPhoneLogin();
    $this->postJson('/api/v1/auth/otp', ['phone' => '+9647700000042'])->assertAccepted();
    $this->postJson('/api/v1/auth/verify', ['phone' => '+9647700000042', 'code' => sentCode(), 'from' => strtolower($inviter->invite_code)])->assertSuccessful();
    $new = Driver::query()->whereRelation('user', 'phone_e164', '+9647700000042')->sole();
    expect($new->invited_by_id)->toBe($inviter->id);

    // They registered, were approved and drove.
    $new->delete();
    $new = member(['invited_by_id' => $inviter->id]);
    finishedTrip($new);
    finishedTrip($new);
    expect(pointsOf($inviter))->toBe(['invite' => 20])->and(Points::of($new))->toBe(50)
        ->and($inviter->user->notifications()->first()->data['words']['ar']['text'])->toBe('سائق جديد عن طريقك. رصيدك الآن 20 نقطة.')
        // The other driver's trip is not theirs to see.
        ->and($this->actingAs($inviter->user)->getJson('/api/v1/me/loyalty')->json('data.history.0.about'))->toBeNull();
});

it('takes an invitation only from a driver who has just begun', function () {
    $inviter = member();
    $code = Invitations::code($inviter);
    expect($code)->toMatch('/^[A-HJ-NP-Z2-9]{7}$/')->and(Invitations::code($inviter->refresh()))->toBe($code);

    $draft = Driver::factory()->create(['status' => DriverStatus::Draft]);
    foreach ([[$inviter, $code], [member(), $code], [$draft, 'NOBODY2'], [$draft, ''], [$draft, null]] as [$driver, $from]) {
        Invitations::accept($driver, $from);
        expect($driver->refresh()->invited_by_id)->toBeNull();
    }
    Invitations::accept($draft, " {$code} ");
    Invitations::accept($draft, Invitations::code(member()));
    expect($draft->refresh()->invited_by_id)->toBe($inviter->id);
});

// ---- Rewards

it('shows a driver nothing of it until the owner opens the program', function () {
    $driver = member();
    $this->actingAs($driver->user)->getJson('/api/v1/me/loyalty')->assertNotFound();
    $this->postJson('/api/v1/me/loyalty/requests', ['reward' => LoyaltyReward::factory()->create()->id], ['Accept-Language' => 'ar'])
        ->assertNotFound()->assertJsonPath('message', 'البرنامج متوقف الآن، ونقاطك محفوظة. عندك سؤال عن مكافأة؟ راسلنا.');
    $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.loyalty', null);

    loyaltyProgram();
    $this->getJson('/api/v1/me', ['Accept-Language' => 'ar'])->assertJsonPath('data.loyalty', ['points' => 'لا نقاط', 'level' => 'برونزي']);
    $this->actingAs(Driver::factory()->complete(DriverStatus::Submitted)->create()->user)->getJson('/api/v1/me')->assertJsonPath('data.loyalty', null);
    $this->getJson('/api/v1/me/loyalty')->assertConflict();
});

it('gives the app everything on the page, and nothing about what it costs us', function () {
    loyaltyProgram();
    $driver = member();
    $trip = finishedTrip($driver);
    LoyaltyReward::factory()->create(['points' => 20, 'stock' => 3, 'cost_usd' => '6.5']);
    LoyaltyReward::factory()->create(['points' => 60, 'name_en' => null]);
    LoyaltyReward::factory()->create(['is_active' => false]);
    LoyaltyReward::factory()->create(['stock' => 0]);

    $page = $this->actingAs($driver->user)->getJson('/api/v1/me/loyalty', ['Accept-Language' => 'en'])->assertOk()->json('data');
    expect($page['program'])->toBe('Horizon Companions')->and($page['points'])->toBe(25)->and($page['trips'])->toBe('1 trip')
        ->and($page['next'])->toBe(['name' => 'Silver', 'left' => '5 trips', 'percent' => 16])
        ->and(array_column($page['levels'], 'from'))->toBe(['From the first trip', 'From 6 trips a year', 'From 15 trips a year', 'From 30 trips a year'])
        ->and(array_column($page['earn'], 'points', 'reason'))->toBe(['trip_home' => 10, 'trip_abroad' => 20, 'clean_trip' => 5, 'holiday_trip' => 15, 'invite' => 20])
        ->and(array_column($page['rewards'], 'missing'))->toBe([null, '35 points short'])->and(array_column($page['rewards'], 'name'))->toBe(['Fuel card', 'بطاقة وقود'])
        ->and($page['rewards'][0]['stock'])->toBe(3)->and($page['history'][0]['about'])->toBe($trip->tracking_no)
        ->and(json_encode($page))->not->toContain('cost')->not->toContain('6.5')->not->toContain('usd');
});

it('promises nothing for an invitation when the owner gives no points for it', function () {
    $program = loyaltyProgram();
    $this->actingAs(member()->user)->getJson('/api/v1/me/loyalty', ['Accept-Language' => 'ar'])->assertJsonPath('data.invite.points', '20 نقطة');
    loyaltyProgram(change: ['points' => [...$program->points, 'invite' => 0]]);
    $this->getJson('/api/v1/me/loyalty')->assertOk()->assertJsonPath('data.invite', null);
});

it('takes the points when a reward is chosen, once for one press', function () {
    loyaltyProgram();
    $office = staff('admin');
    $driver = member();
    finishedTrip($driver);
    $reward = LoyaltyReward::factory()->create(['points' => 20, 'stock' => 2]);

    $choose = fn (string $key) => $this->actingAs($driver->user)->postJson('/api/v1/me/loyalty/requests', ['reward' => $reward->id], ['Idempotency-Key' => $key, 'Accept-Language' => 'ar']);
    $choose('one')->assertOk()->assertJsonPath('data.points', 5)->assertJsonPath('data.requests.0.status.label', 'ننظر في طلبك')->assertJsonPath('data.requests.0.can_cancel', true);
    $choose('one')->assertOk();
    expect(LoyaltyRequest::query()->count())->toBe(1)->and($reward->refresh()->stock)->toBe(1)->and(Points::of($driver))->toBe(5)
        ->and($office->notifications()->get()->pluck('data.title')->all())->toContain('سائق تجريبي اختار مكافأة');

    $choose('two')->assertConflict()->assertJson(['reason' => 'few_points', 'message' => 'رصيدك لا يكفي. ينقصك 15 نقطة.']);
    $this->postJson('/api/v1/me/loyalty/requests', [])->assertUnprocessable();
    $this->postJson('/api/v1/me/loyalty/requests', ['reward' => 999])->assertNotFound();
    expect($reward->refresh()->stock)->toBe(1);
});

it('refuses a reward that is gone', function () {
    loyaltyProgram();
    $driver = member();
    app(CorrectPoints::class)($driver, 500, 'هدية البداية', User::factory()->create());
    $choose = fn (LoyaltyReward $reward) => refusal(fn () => app(ChooseReward::class)($driver, $reward, asDriver($driver)));

    foreach ([['stock' => 0], ['is_active' => false], ['deleted_at' => now()]] as $gone) {
        expect($choose(LoyaltyReward::factory()->create($gone)))->toBe(Refusal::NoReward);
    }
    $last = LoyaltyReward::factory()->create(['stock' => 1]);
    expect($choose($last))->toBeNull()->and($choose($last))->toBe(Refusal::NoReward)->and(Points::of($driver))->toBe(400);
    loyaltyProgram(false);
    expect($choose(LoyaltyReward::factory()->create()))->toBe(Refusal::NoReward);
});

it('takes no more points than the driver said yes to', function () {
    loyaltyProgram();
    $driver = member();
    app(CorrectPoints::class)($driver, 500, 'هدية البداية', User::factory()->create());
    $reward = LoyaltyReward::factory()->create(['points' => 20]);
    $seen = $this->actingAs($driver->user)->getJson('/api/v1/me/loyalty')->assertOk()->json('data.rewards.0.price');
    expect($seen)->toBe(20);
    $choose = fn (int $points) => $this->postJson('/api/v1/me/loyalty/requests', ['reward' => $reward->id, 'points' => $points], ['Accept-Language' => 'ar']);

    // The office raises it while the driver reads "we take 20 points".
    $reward->update(['points' => 400]);
    $choose($seen)->assertConflict()->assertJson(['reason' => 'reward_changed', 'message' => 'تغيّرت نقاط هذه المكافأة، وهي الآن 400 نقطة. لم نأخذ شيئاً من رصيدك.']);
    expect(Points::of($driver))->toBe(500)->and(LoyaltyRequest::query()->count())->toBe(0);
    $choose(400)->assertOk()->assertJsonPath('data.points', 100);

    // Deleted: a reason the driver can read, not an error of ours.
    $reward->delete();
    $choose(400)->assertConflict()->assertJson(['reason' => 'no_reward', 'message' => 'لم تعد هذه المكافأة متاحة.']);
});

it('gives points and stock back when a reward is called off or refused', function () {
    loyaltyProgram();
    $driver = member();
    app(CorrectPoints::class)($driver, 200, 'هدية البداية', User::factory()->create());
    $reward = LoyaltyReward::factory()->create(['stock' => 5]);
    $choose = fn (): LoyaltyRequest => app(ChooseReward::class)($driver, $reward, asDriver($driver));
    $settle = app(SettleReward::class);
    $office = Origin::staff(User::factory()->create());

    $first = $choose();
    // Not another driver's.
    $this->actingAs(member()->user)->deleteJson("/api/v1/me/loyalty/requests/{$first->id}")->assertNotFound();
    $this->actingAs($driver->user)->deleteJson("/api/v1/me/loyalty/requests/{$first->id}")->assertOk()->assertJsonPath('data.points', 200)->assertJsonPath('data.requests.0.status.value', 'cancelled');
    $this->deleteJson("/api/v1/me/loyalty/requests/{$first->id}")->assertConflict()->assertJsonPath('reason', 'reward_settled');
    expect($reward->refresh()->stock)->toBe(5)->and($driver->user->notifications()->count())->toBe(0);

    // Deleted meanwhile: the driver still gets the points back.
    $second = $choose();
    $settle->approve($second, $office);
    $this->deleteJson("/api/v1/me/loyalty/requests/{$second->id}")->assertConflict();
    $reward->delete();
    $settle->refuse($second, $office, 'نفدت البطاقات');
    expect(Points::of($driver))->toBe(200)->and(LoyaltyReward::withTrashed()->find($reward->id)->stock)->toBe(5)
        ->and(refusal(fn () => $settle->refuse($second, $office, 'مرة أخرى')))->toBe(Refusal::RewardSettled)
        ->and(refusal(fn () => $settle->give($second, $office)))->toBe(Refusal::RewardSettled)
        ->and($driver->user->notifications()->reorder('created_at')->get()->pluck('data.kind')->sort()->values()->all())->toBe(['reward_approved', 'reward_refused'])
        ->and($driver->user->notifications()->get()->pluck('data')->firstWhere('kind', 'reward_refused')['words']['ar']['text'])->toContain('السبب: نفدت البطاقات');
});

it('records a reward that was handed over', function () {
    loyaltyProgram();
    $driver = member();
    app(CorrectPoints::class)($driver, 100, 'هدية البداية', User::factory()->create());
    $request = app(ChooseReward::class)($driver, LoyaltyReward::factory()->create(), asDriver($driver));
    $given = app(SettleReward::class)->give($request, Origin::staff($office = User::factory()->create()), 'بطاقة رقم 5');

    expect($given->status)->toBe(RewardStatus::Given)->and($given->given_at)->not->toBeNull()->and($given->handled_by)->toBe($office->id)->and(Points::of($driver))->toBe(0)
        ->and(refusal(fn () => app(SettleReward::class)->cancel($given, asDriver($driver))))->toBe(Refusal::RewardSettled);
});

it('corrects points with a reason, never below zero', function () {
    $driver = member();
    $staff = User::factory()->create();
    app(CorrectPoints::class)($driver, 10, 'نقلة قديمة', $staff);
    expect(refusal(fn () => app(CorrectPoints::class)($driver, -11, 'خطأ', $staff)))->toBe(Refusal::FewPoints);
    $line = app(CorrectPoints::class)($driver, -10, 'خطأ', $staff);
    expect(Points::of($driver))->toBe(0)->and($line->reason)->toBe(PointReason::Correction)->and($line->created_by)->toBe($staff->id);
});

// ---- New loads for the higher levels first

it('opens a new load to the higher levels first', function () {
    loyaltyProgram();
    $load = Load::factory()->create(['early_access' => true]);
    [$bronze, $silver, $gold] = [driverFor($load), driverFor($load), driverFor($load)];
    pastTrips($silver, 6);
    pastTrips($gold, 15);
    $heard = fn (): array => array_map(fn (Driver $driver): int => $driver->user->notifications()->count(), [$bronze, $silver, $gold]);

    Queue::fake([TellDriversOfLoad::class]);
    $load = app(RunLoad::class)->publish($load);
    expect($load->public_at->toDateTimeString())->toBe('2027-03-10 09:30:00');
    Queue::assertPushed(TellDriversOfLoad::class, 3);
    $moments = Queue::pushed(TellDriversOfLoad::class)->map(fn (TellDriversOfLoad $job): ?string => $job->delay?->format('H:i'))->all();
    expect($moments)->toBe([null, '09:20', '09:30']);

    $tell = new TellDriversOfLoad($load->id);
    $tell->handle();
    expect($heard())->toBe([0, 0, 1]);

    // The others see it, with the time it opens for them.
    $this->actingAs($bronze->user)->getJson("/api/v1/loads/{$load->id}", ['Accept-Language' => 'ar'])->assertOk()
        ->assertJsonPath('data.refusal', ['reason' => 'not_yet', 'message' => 'هذه النقلة جديدة وتُفتح لك الساعة 12:30 م.']);
    $this->getJson('/api/v1/loads')->assertJsonCount(1, 'data');
    $this->postJson("/api/v1/loads/{$load->id}/place")->assertConflict()->assertJsonPath('reason', 'not_yet');
    $take = fn (Driver $driver) => refusal(fn () => app(AcceptLoad::class)($load, $driver, asDriver($driver)));
    expect($take($silver))->toBe(Refusal::NotYet);

    $this->travelTo('2027-03-10 09:20:00');
    $tell->handle();
    expect($heard())->toBe([0, 1, 1])->and($take($silver))->toBeNull()->and($take($bronze))->toBe(Refusal::NotYet);

    $this->travelTo('2027-03-10 09:30:00');
    $tell->handle();
    $tell->handle();
    expect($heard())->toBe([1, 1, 1])->and($take($bronze))->toBeNull()->and($bronze->places()->sole()->status)->toBe(PlaceStatus::Taken);
});

it('takes the head start away after three late cancellations, until they are old or excused', function () {
    loyaltyProgram();
    $gold = member();
    pastTrips($gold, 15);
    $late = fn (int $daysAgo, PlaceStatus $as = PlaceStatus::Left, bool $isLate = true): LoadPlace => endedPlace($gold, $daysAgo, $as, $isLate);
    $early = fn (): int => app(Program::class)->standing($gold)->earlyMinutes();
    $held = fn (string $locale = 'ar'): ?string => $this->actingAs($gold->user)->getJson('/api/v1/me/loyalty', ['Accept-Language' => $locale])->assertOk()->json('data.held');

    // Two of their own, and what does not count: in good time, long ago, or a place their company gave up.
    $late(80);
    $late(40, PlaceStatus::NoShow);
    $late(1, isLate: false);
    $late(91);
    $late(2, PlaceStatus::Removed);
    expect($early())->toBe(30)->and($held())->toBeNull();

    // The third: held back until the first of the three is 90 days old. Points and level stay.
    $third = $late(5);
    expect($early())->toBe(0)->and($held())->toBe('بسبب إلغاءات متأخرة، تُفتح لك النقلات الجديدة مع الجميع حتى 20 آذار. عندك عذر؟ راسلنا.')
        ->and($held('en'))->toContain('until 20 March')
        ->and($this->getJson('/api/v1/me/loyalty', ['Accept-Language' => 'en'])->json('data.level.gains'))->toBe(['Your pay is handled first'])
        ->and(app(Program::class)->standing($gold)->level->number)->toBe(3);
    $load = app(RunLoad::class)->publish(Load::factory()->create(['early_access' => true]));
    $gold->products()->sync([$load->product_id]);
    $gold->update(['works_abroad' => true]);
    expect(refusal(fn () => app(AcceptLoad::class)($load, $gold->fresh(), asDriver($gold))))->toBe(Refusal::NotYet);

    // An accepted excuse counts at once, and so does time.
    app(LeaveLoad::class)->excuse($third, Origin::staff(User::factory()->create()));
    expect($early())->toBe(30);
    $late(5);
    expect($early())->toBe(0);
    $this->travelTo('2027-03-20 09:00:01');
    expect($early())->toBe(30);
});

it('follows the owner in how many late cancellations matter', function (int $limit, int $days, int $early) {
    loyaltyProgram(change: ['late_limit' => $limit, 'late_days' => $days]);
    $gold = member();
    pastTrips($gold, 15);
    foreach ([20, 20, 20] as $daysAgo) {
        endedPlace($gold, $daysAgo);
    }
    expect(app(Program::class)->standing($gold)->earlyMinutes())->toBe($early);
})->with(['never' => [0, 90, 30], 'after one' => [1, 90, 0], 'after four' => [4, 90, 30], 'only two weeks' => [3, 14, 30]]);

it('opens a load to a driver who is held back when it opens to everybody, also when every level goes ahead', function () {
    loyaltyProgram(change: ['levels' => [['name_ar' => 'واحد', 'name_en' => 'One', 'trips' => 0, 'early_minutes' => 10, 'gain_ar' => null, 'gain_en' => null]]]);
    Queue::fake([TellDriversOfLoad::class]);
    app(RunLoad::class)->publish(Load::factory()->create(['early_access' => true]));
    expect(Queue::pushed(TellDriversOfLoad::class)->map(fn (TellDriversOfLoad $job): ?string => $job->delay?->format('H:i'))->all())->toBe([null, '09:10']);
});

it('lets the office give a place at once', function () {
    loyaltyProgram();
    $load = app(RunLoad::class)->publish(Load::factory()->create(['early_access' => true]));
    $driver = driverFor($load);
    expect(refusal(fn () => app(AcceptLoad::class)($load, $driver, Origin::staff(User::factory()->create()))))->toBeNull();
});

it('opens to everyone at once when nobody asked for early access', function (bool $open, array $load, array $settings = []) {
    loyaltyProgram($open, $settings);
    expect(app(RunLoad::class)->publish(Load::factory()->create($load))->public_at)->toBeNull();
})->with([
    'the program is closed' => [false, ['early_access' => true]],
    'not for this load' => [true, ['early_access' => false]],
    'chosen drivers' => [true, ['early_access' => true, 'audience' => LoadAudience::Chosen]],
    'no level goes ahead' => [true, ['early_access' => true], ['levels' => [['name_ar' => 'واحد', 'name_en' => 'One', 'trips' => 0, 'early_minutes' => 0, 'gain_ar' => null, 'gain_en' => null]]]],
]);

it('says on the privacy page what is kept about points and invitations', function (string $locale, string $sentence) {
    $this->refreshApplicationWithLocale($locale);
    $this->get("/{$locale}/legal/privacy")->assertOk()->assertSee($sentence);
})->with([['ar', 'نحفظ من دعاه حتى نضيف نقاط الدعوة'], ['en', 'we keep who invited them, to add the points for it']]);
