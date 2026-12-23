<?php

use App\Drivers\ReviewDriver;
use App\Enums\DriverStatus;
use App\Enums\LoadStatus;
use App\Enums\NewsKind;
use App\Enums\PaperState;
use App\Enums\PaymentMethod;
use App\Enums\PlaceStatus;
use App\Enums\ShipmentPaperKind;
use App\Enums\ShipmentStatus;
use App\Events\PlaceOffered;
use App\Listeners\TellDriverInApp;
use App\Loads\AcceptLoad;
use App\Loads\JoinWaitingList;
use App\Loads\LeaveLoad;
use App\Loads\RunLoad;
use App\Models\Driver;
use App\Models\Load;
use App\Models\Organization;
use App\Models\Shipment;
use App\Models\ShipmentPaper;
use App\Models\User;
use App\Notifications\DriverNews;
use App\Push\PushService;
use App\Shipments\CancelShipment;
use App\Shipments\Papers\SendPaper;
use App\Shipments\Papers\TripPapers;
use App\Shipments\Pay\ChangeFee;
use App\Shipments\Pay\PayDriver;
use App\Shipments\StartShipment;
use App\Support\Origin;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Client\Factory as HttpClient;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Minishlink\WebPush\VAPID;
use NotificationChannels\WebPush\WebPushChannel;

/** @return list<string> the kinds of news in the driver's list, the oldest first */
function newsOf(Driver $driver): array
{
    return $driver->user->notifications()->reorder('created_at')->get()->map(fn ($news) => $news->data['kind'])->all();
}

/** The driver's phone may ring: with keys, and a browser that gave us its address. */
function ringingPhone(User $user, string $name = 'phone'): string
{
    config(['webpush.vapid.public_key' => ($keys = VAPID::createVapidKeys())['publicKey'], 'webpush.vapid.private_key' => $keys['privateKey']]);
    Http::preventStrayRequests();
    Http::fake(['fcm.googleapis.com/*' => Http::response('', 201)]);
    $user->updatePushSubscription($address = "https://fcm.googleapis.com/fcm/send/{$name}", VAPID::createVapidKeys()['publicKey'], rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '='), 'aes128gcm');

    return $address;
}

beforeEach(function (): void {
    config(['sarh.features.driver_app' => true]);
    // Daytime in Baghdad: a phone may ring.
    $this->travelTo('2027-03-10 09:00:00');
});

it('tells every driver who could take a new load, once', function () {
    $load = Load::factory()->create();
    [$first, $second] = [driverFor($load), driverFor($load)];
    $others = [
        driverFor($load, ['is_available' => false]),
        tap(driverFor($load), fn (Driver $driver) => $driver->products()->detach()),
        Driver::factory()->complete(DriverStatus::Submitted)->create(['is_available' => true]),
    ];

    $load = app(RunLoad::class)->publish($load);
    expect(newsOf($first))->toBe(['new_load'])->and(newsOf($second))->toBe(['new_load']);
    foreach ($others as $other) {
        expect(newsOf($other))->toBe([]);
    }

    // Opened again: who heard of it is not told twice.
    app(RunLoad::class)->close($load);
    app(RunLoad::class)->reopen($load->refresh());
    expect(newsOf($first))->toBe(['new_load']);

    $this->actingAs($first->user)->getJson('/api/v1/me/news', ['Accept-Language' => 'ar'])->assertOk()->assertJsonPath('unread', 1)
        ->assertJsonPath('data.0.link', "#load-{$load->id}")->assertJsonPath('data.0.is_new', true)
        ->assertJsonPath('data.0.title', 'نقلة جديدة: '.$load->product->localized('name', 'ar')->text);
    $english = $this->getJson('/api/v1/me/news', ['Accept-Language' => 'en'])->json('data.0');
    expect($english['title'])->toStartWith('New load: ')->and($english['text'])->toContain('عمّان')
        // Others see the phone's screen too: no pay and no names of sites.
        ->and(json_encode($english))->not->toContain('1,250')->not->toContain($load->destination->name);

    $this->postJson('/api/v1/me/news/read')->assertNoContent();
    $this->getJson('/api/v1/me/news')->assertJsonPath('unread', 0)->assertJsonPath('data.0.is_new', false);
    // Everyone has a list of their own.
    $this->actingAs($second->user)->getJson('/api/v1/me/news')->assertJsonPath('unread', 1);
});

it('tells the next driver of a place that came free, and that the time ran out', function () {
    $load = Load::factory()->open(1)->create();
    [$first, $second] = [driverFor($load), driverFor($load)];
    $place = app(AcceptLoad::class)($load, $first, asDriver($first));
    app(JoinWaitingList::class)($load, $second, asDriver($second));
    expect(newsOf($first))->toBe([], 'what the driver tapped is no news')->and(newsOf($second))->toBe([]);

    app(LeaveLoad::class)($place, asDriver($first));
    expect(newsOf($second))->toBe(['place_offered'])->and(newsOf($first))->toBe([]);
    $offer = $second->user->notifications()->first()->data;
    expect($offer['words']['ar']['text'])->toContain('12:30')->and($offer['words']['en']['text'])->toContain('12:30 PM')->and($offer['link'])->toBe("#load-{$load->id}");

    $this->travel(31)->minutes();
    $this->artisan('loads:tick')->assertSuccessful();
    expect($second->places()->first()->status)->toBe(PlaceStatus::Expired)->and(newsOf($second))->toBe(['place_offered', 'offer_expired']);
});

it('tells a driver of a trip the office gave or took away', function () {
    $staff = Origin::staff(staff('admin'));
    $load = Load::factory()->open()->create();
    $driver = driverFor($load);
    $place = app(AcceptLoad::class)($load, $driver, $staff);
    expect(newsOf($driver))->toBe(['trip_given']);

    $this->travel(1)->minutes();
    app(LeaveLoad::class)($place, $staff, 'تأجل التحميل');
    expect(newsOf($driver))->toBe(['trip_given', 'trip_cancelled']);
    expect($driver->user->notifications()->get()->firstWhere('data.kind', 'trip_cancelled')->data['words']['ar']['text'])->toContain('السبب: تأجل التحميل');

    // The same without an announcement.
    $trip = Shipment::factory()->create(['driver_fee' => 900]);
    $other = Driver::factory()->complete(DriverStatus::Approved)->create();
    $trip = app(StartShipment::class)->assign($trip, $other, $staff);
    $this->travel(1)->minutes();
    app(CancelShipment::class)($trip, $staff, 'الزبون ألغى الطلب');
    expect(newsOf($other))->toBe(['trip_given', 'trip_cancelled']);
});

it('tells every driver of a load that is cancelled as a whole', function () {
    $load = Load::factory()->open()->create();
    $driver = driverFor($load);
    app(AcceptLoad::class)($load, $driver, asDriver($driver));

    app(RunLoad::class)->cancel($load, Origin::staff(staff('admin')), 'توقف المصنع');
    expect(newsOf($driver))->toBe(['trip_cancelled']);
});

it('does not tell a driver who only waited that their trip is cancelled', function () {
    $load = Load::factory()->open(1)->create();
    app(AcceptLoad::class)($load, $first = driverFor($load), asDriver($first));
    app(JoinWaitingList::class)($load, $waits = driverFor($load), asDriver($waits));

    app(RunLoad::class)->cancel($load, Origin::staff(staff('admin')), 'توقف المصنع');
    expect(newsOf($waits))->toBe(['offer_expired'])->and(newsOf($first))->toBe(['trip_cancelled']);
});

it('asks for the certificate again when the photo shows something else', function () {
    Storage::fake(ShipmentPaper::DISK);
    $reader = fakePaperReader();
    $reader->found = false;
    $trip = Shipment::factory()->driven(ShipmentStatus::AtLoading)->create();
    $trip->driver->update(['reading_consent_at' => now()]);
    app(SendPaper::class)($trip, ShipmentPaperKind::Certificate, UploadedFile::fake()->image('paper.jpg', 900, 1200), asDriver($trip->driver));
    expect(TripPapers::certificate($trip->refresh()))->toBe(PaperState::Again)->and(newsOf($trip->driver))->toBe(['certificate_again']);

    // A photo that could be read is no news.
    $reader->found = true;
    app(SendPaper::class)($trip, ShipmentPaperKind::Certificate, UploadedFile::fake()->image('better.jpg', 900, 1200), asDriver($trip->driver));
    expect(newsOf($trip->driver))->toBe(['certificate_again']);
});

it('tells of a payment and of a changed fee, and nothing of a cargo company\'s money', function () {
    $accounts = Origin::staff(staff('admin'));
    $trip = Shipment::factory()->driven(ShipmentStatus::Delivered)->create(['driver_fee' => 1250]);
    app(PayDriver::class)($trip, '500', PaymentMethod::Cash, now(), $accounts);
    app(ChangeFee::class)($trip, '1300', 'USD', $accounts, 'انتظار عند الحدود');
    expect(newsOf($trip->driver))->toEqualCanonicalizing(['paid', 'fee_changed'])
        ->and($trip->driver->user->notifications()->pluck('data')->map(fn (array $data) => collect($data)->except('told')->all())->toJson())->not->toContain('500')->not->toContain('1300')->not->toContain('1,300');

    $company = Shipment::factory()->driven(ShipmentStatus::Delivered)->create(['driver_fee' => 1250, 'carrier_id' => Organization::factory()->carrier()]);
    app(PayDriver::class)($company, '500', PaymentMethod::Cash, now(), $accounts);
    app(ChangeFee::class)($company, '1300', 'USD', $accounts, 'انتظار عند الحدود');
    expect(newsOf($company->driver))->toBe([]);
});

it('tells a driver that the registration is approved or needs a correction', function () {
    $driver = Driver::factory()->complete(DriverStatus::Submitted)->create();
    app(ReviewDriver::class)->reject($driver, staff('admin'), 'صورة الهوية غير واضحة');
    expect(newsOf($driver))->toBe(['sent_back'])->and($driver->user->notifications()->first()->data['words']['en']['text'])->toBe('صورة الهوية غير واضحة');

    $this->travel(5)->minutes();
    $driver->update(['status' => DriverStatus::Submitted]);
    app(ReviewDriver::class)->approve($driver, staff('admin'));
    expect(newsOf($driver))->toBe(['sent_back', 'approved']);
});

it('rings the phone, encrypted, in the driver\'s language, once', function () {
    $driver = Driver::factory()->complete(DriverStatus::Approved)->create();
    $driver->user->update(['locale' => 'en']);
    $address = ringingPhone($driver->user);
    $tell = fn () => DriverNews::tell($driver, NewsKind::TripGiven, '#trip', fn (): array => ['product' => 'Bitumen', 'from' => 'Baiji', 'to' => 'Amman'], 'trip:1');

    Event::fake([NotificationSent::class]);
    $tell();
    $tell();
    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request): bool => $request->url() === $address && $request->header('Urgency') === ['high'] && $request->header('TTL') === ['21600']
        && str_starts_with($request->header('Authorization')[0], 'vapid ') && $request->header('Content-Encoding') === ['aes128gcm'] && ! str_contains($request->body(), 'Bitumen'));
    $sent = Event::dispatched(NotificationSent::class, fn (NotificationSent $sent): bool => $sent->channel === WebPushChannel::class)->sole()[0];
    expect($sent->notification->toWebPush($driver->user)->toArray())->toMatchArray([
        'title' => 'You have a new trip', 'body' => 'Bitumen from Baiji to Amman. Open "My trip" for the details.', 'data' => ['path' => '/driver/en#trip'], 'dir' => 'ltr', 'lang' => 'en',
    ]);
    expect(newsOf($driver))->toBe(['trip_given']);
});

it('forgets a phone that is gone', function () {
    $driver = Driver::factory()->complete(DriverStatus::Approved)->create();
    ringingPhone($driver->user);
    Http::swap(new HttpClient);
    Http::fake(['fcm.googleapis.com/*' => Http::response('', 410)]);
    DriverNews::tell($driver, NewsKind::Approved);
    expect($driver->user->pushSubscriptions()->count())->toBe(0)->and(newsOf($driver))->toBe(['approved']);
});

it('stays silent at night, and in the morning about what is read or over', function () {
    $this->travelTo('2027-03-10 20:30:00'); // 23:30 in Baghdad
    Queue::fake();
    $load = Load::factory()->open()->create();
    $driver = driverFor($load);
    ringingPhone($driver->user);
    $words = fn (): array => ['product' => 'Bitumen', 'from' => 'Baiji', 'to' => 'Amman'];
    DriverNews::tell($driver, NewsKind::NewLoad, "#load-{$load->id}", $words, 'load', $load->id);

    $jobs = Queue::pushed(SendQueuedNotifications::class)->keyBy(fn (SendQueuedNotifications $job): string => $job->channels[0]);
    expect($jobs['database']->delay)->toBeNull()
        ->and($jobs[WebPushChannel::class]->delay->setTimezone('Asia/Baghdad')->format('Y-m-d H:i'))->toBe('2027-03-11 07:00');
    $list = fn () => app()->call([$jobs['database'], 'handle']);
    $ring = fn () => app()->call([$jobs[WebPushChannel::class], 'handle']);

    $list();
    $this->travelTo('2027-03-11 04:00:00');
    $ring();
    Http::assertSentCount(1);

    $load->forceFill(['status' => LoadStatus::Filled])->save();
    $ring();
    Http::assertSentCount(1);

    $load->forceFill(['status' => LoadStatus::Open])->save();
    $driver->user->unreadNotifications()->update(['read_at' => now()]);
    $ring();
    Http::assertSentCount(1);
});

it('does not ring in the morning for a place on a load that was called off in the night', function (bool $isCalledOff) {
    $load = Load::factory()->open(1)->create();
    [$first, $second] = [driverFor($load), driverFor($load)];
    $place = app(AcceptLoad::class)($load, $first, asDriver($first));
    $next = app(JoinWaitingList::class)($load, $second, asDriver($second));
    ringingPhone($second->user);

    $this->travelTo('2027-03-10 20:30:00'); // 23:30 in Baghdad
    Queue::fake();
    app(LeaveLoad::class)($place, asDriver($first));
    expect($next->refresh()->isOfferOpen())->toBeTrue();
    app(TellDriverInApp::class)->handlePlaceOffered(new PlaceOffered($next));
    $ring = Queue::pushed(SendQueuedNotifications::class, fn (SendQueuedNotifications $job): bool => $job->channels === [WebPushChannel::class])->sole();
    $isCalledOff && app(RunLoad::class)->cancel($load->refresh(), Origin::staff(staff('admin')), 'توقف المصنع');

    $this->travelTo('2027-03-11 04:00:00');
    app()->call([$ring, 'handle']);
    Http::assertSentCount($isCalledOff ? 0 : 1);
})->with(['called off' => true, 'still open' => false]);

it('rings only with keys, with a phone, and for news worth a sound', function () {
    $driver = Driver::factory()->complete(DriverStatus::Approved)->create();
    DriverNews::tell($driver, NewsKind::Approved, once: 'no phone');
    ringingPhone($driver->user);
    DriverNews::tell($driver, NewsKind::OfferExpired, once: 'quiet');
    config(['webpush.vapid.public_key' => null]);
    DriverNews::tell($driver, NewsKind::Approved, once: 'no keys');
    Http::assertNothingSent();
    expect(newsOf($driver))->toHaveCount(3);
});

// The phone's address ------------------------------------------------------------------

it('keeps the phones of whoever is signed in on them', function () {
    [$first, $second] = Driver::factory()->complete(DriverStatus::Approved)->count(2)->create()->map->user;
    $phone = fn (string $name): array => ['endpoint' => "https://fcm.googleapis.com/fcm/send/{$name}", 'keys' => ['p256dh' => str_repeat('B', 87), 'auth' => str_repeat('a', 22)], 'encoding' => 'aes128gcm'];

    $this->actingAs($first)->postJson('/api/v1/me/push', $phone('one'))->assertNoContent();
    $this->postJson('/api/v1/me/push', $phone('one'))->assertNoContent();
    expect($first->pushSubscriptions()->count())->toBe(1);

    // Another driver signs in on the same phone.
    $this->actingAs($second)->postJson('/api/v1/me/push', $phone('one'))->assertNoContent();
    expect($first->pushSubscriptions()->count())->toBe(0)->and($second->pushSubscriptions()->count())->toBe(1);

    foreach (['two', 'three', 'four'] as $name) {
        $this->travel(1)->minutes();
        $this->postJson('/api/v1/me/push', $phone($name))->assertNoContent();
    }
    expect($second->pushSubscriptions()->pluck('endpoint')->map(basename(...))->sort()->values()->all())->toBe(['four', 'three', 'two']);

    // Nobody can silence another driver's phone.
    $this->actingAs($first)->deleteJson('/api/v1/me/push', ['endpoint' => $phone('two')['endpoint']])->assertNoContent();
    expect($second->pushSubscriptions()->count())->toBe(3);
    $this->actingAs($second)->deleteJson('/api/v1/me/push', ['endpoint' => $phone('two')['endpoint']])->assertNoContent();
    expect($second->pushSubscriptions()->count())->toBe(2);
});

it('writes only to the browsers\' own push services', function (string $address, bool $isAllowed) {
    expect(PushService::allows($address))->toBe($isAllowed);
})->with([
    ['https://fcm.googleapis.com/fcm/send/abc', true],
    ['https://updates.push.services.mozilla.com/wpush/v2/abc', true],
    ['https://web.push.apple.com/abc', true],
    ['https://wns2-par02p.notify.windows.com/w/?token=abc', true],
    ['http://fcm.googleapis.com/fcm/send/abc', false],
    ['https://fcm.googleapis.com:8443/abc', false],
    ['https://fcm.googleapis.com@127.0.0.1/abc', false],
    ['https://fcm.googleapis.com.example.com/abc', false],
    ['https://evil-push.apple.com.example.com/abc', false],
    ['https://127.0.0.1/abc', false],
    ['http://mariadb:3306/', false],
    ['', false],
]);

it('refuses a wrong phone and people who are not signed in', function () {
    $this->postJson('/api/v1/me/push', [])->assertUnauthorized();
    $this->getJson('/api/v1/me/news')->assertUnauthorized();
    $this->actingAs(Driver::factory()->complete(DriverStatus::Approved)->create()->user);
    $this->postJson('/api/v1/me/push', ['endpoint' => 'http://redis:6379/', 'keys' => ['p256dh' => 'x', 'auth' => 'y']])->assertJsonValidationErrors(['endpoint']);
    $this->postJson('/api/v1/me/push', ['endpoint' => 'https://fcm.googleapis.com/x', 'encoding' => 'none'])->assertJsonValidationErrors(['keys.p256dh', 'keys.auth', 'encoding']);
});

// Papers ---------------------------------------------------------------------------------

it('reminds of a paper 30, 14 and 3 days before its end, each once', function () {
    $driver = Driver::factory()->complete(DriverStatus::Approved)->create(['licence_expires_on' => '2027-04-09', 'passport_expires_on' => null]);
    $driver->vehicle->update(['registration_expires_on' => '2028-01-01']);
    $waiting = Driver::factory()->complete(DriverStatus::Submitted)->create(['licence_expires_on' => '2027-03-12']);
    $remind = function (string $day) use ($driver): int {
        $this->travelTo("{$day} 06:15:00");
        $this->artisan('drivers:remind')->assertSuccessful();

        return count(newsOf($driver));
    };

    expect($remind('2027-03-09'))->toBe(0)
        ->and($remind('2027-03-10'))->toBe(1)
        ->and($remind('2027-03-11'))->toBe(1)
        ->and($remind('2027-03-27'))->toBe(2) // the 26th was missed
        ->and($remind('2027-04-06'))->toBe(3)
        ->and($remind('2027-04-09'))->toBe(3)
        ->and($remind('2027-04-10'))->toBe(3)
        ->and(newsOf($waiting))->toBe([]);
    $first = $driver->user->notifications()->reorder('created_at')->first()->data;
    expect($first['words']['ar'])->toBe(['title' => 'إجازة السوق: تاريخ الانتهاء قريب', 'text' => 'تنتهي يوم 9 نيسان 2027. جدّدها وأرسل صورتها حتى لا تفوتك النقلات.'])->and($first['link'])->toBe('#file');

    // Renewed: the next year is another matter.
    $driver->update(['licence_expires_on' => '2028-04-09']);
    expect($remind('2028-03-10'))->toBe(4);
    $driver->vehicle->update(['insurance_expires_on' => '2028-03-13']);
    expect($remind('2028-03-10'))->toBe(5);
});

it('keeps two events of the same second in order, and shows older news below', function () {
    $driver = Driver::factory()->complete(DriverStatus::Approved)->create()->load('user');
    $kinds = [NewsKind::Points, NewsKind::NewLoad, NewsKind::CertificateAgain, NewsKind::Paid, NewsKind::LevelUp, NewsKind::TripGiven];
    // Told by a release that did not note the time yet.
    DriverNews::tell($driver, NewsKind::Approved);
    $old = $driver->user->notifications()->sole();
    $old->forceFill(['data' => Arr::except($old->data, 'told'), 'created_at' => now()->subDay()])->save();
    foreach ($kinds as $kind) {
        DriverNews::tell($driver, $kind, facts: fn (): array => ['name' => 'x', 'product' => 'x', 'points' => 'x', 'amount' => 'x']);
    }
    expect($this->actingAs($driver->user)->getJson('/api/v1/me/news')->assertOk()->json('data.*.kind'))
        ->toBe([...array_reverse(array_map(fn (NewsKind $kind): string => $kind->value, $kinds)), 'approved']);
});

it('forgets news after half a year', function () {
    $driver = Driver::factory()->complete(DriverStatus::Approved)->create();
    DriverNews::tell($driver, NewsKind::Approved, once: 'old');
    $this->travel(181)->days();
    DriverNews::tell($driver, NewsKind::Approved, once: 'new');
    $forget = collect(app(Schedule::class)->events())->first(fn ($event) => $event->description === 'news:forget');
    $forget->run(app());
    expect($driver->user->notifications()->count())->toBe(1);
});

it('says on the privacy page how notifications travel, and what stays on the phone', function (string $locale, string $sentence) {
    $this->refreshApplicationWithLocale($locale);
    $this->get("/{$locale}/legal/privacy")->assertOk()->assertSee($sentence);
})->with([['ar', 'وتصل مشفّرة عبر خدمة التنبيهات'], ['en', 'for 14 days at most']]);

it('forgets the news and the phones of a driver whose file is deleted', function () {
    $driver = Driver::factory()->create();
    $this->actingAs($driver->user)->postJson('/api/v1/me/push', [
        'endpoint' => 'https://fcm.googleapis.com/fcm/send/one', 'keys' => ['p256dh' => str_repeat('B', 87), 'auth' => str_repeat('a', 22)], 'encoding' => 'aes128gcm',
    ])->assertNoContent();
    $driver->user->notifications()->create(['id' => (string) Str::uuid(), 'type' => 'news', 'data' => []]);

    app(ReviewDriver::class)->delete($driver);

    expect(User::query()->find($driver->user_id))->toBeNull()
        ->and(DB::table('push_subscriptions')->count())->toBe(0)
        ->and(DB::table('notifications')->where('notifiable_id', $driver->user_id)->count())->toBe(0);
});
