<?php

use App\Certificates\CertificateFacts;
use App\Certificates\RecordCertificate;
use App\Customs\OpenClearance;
use App\Drivers\Reading\PaperReader;
use App\Enums\CertificateBasis;
use App\Enums\DriverDocument;
use App\Enums\DriverStatus;
use App\Enums\OrganizationType;
use App\Enums\ProductFamily;
use App\Enums\Refusal;
use App\Enums\ShipmentStatus;
use App\Enums\SiteType;
use App\Enums\Source;
use App\Models\CustomsClearance;
use App\Models\Driver;
use App\Models\Load;
use App\Models\LoadingCertificate;
use App\Models\Organization;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Shipment;
use App\Models\Site;
use App\Models\User;
use App\Models\WhatsAppConversation;
use App\Settings\BotSettings;
use App\Settings\CustomsSettings;
use App\Settings\LoyaltySettings;
use App\Settings\SalesSettings;
use App\Support\Origin;
use App\Support\Refused;
use App\Support\StorageVolume;
use Database\Seeders\DemoCatalogueSeeder;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Pest\Browser\ServerManager;
use Pest\Browser\Support\Port;
use Tests\Support\FakePaperReader;
use Tests\Support\PlaywrightServer;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(fn () => fakeMediaDisk())
    ->in('Feature', 'Browser');

pest()->group('browser')->in('Browser');

// Keep the Playwright server's stdin open (see tests/Support/PlaywrightServer.php).
(function (): void {
    $manager = ServerManager::instance();
    (new ReflectionProperty($manager, 'playwright'))->setValue(
        $manager,
        new PlaywrightServer(dirname(__DIR__), '127.0.0.1', Port::find()),
    );
})();

/** Site-map paths that exist from step 1, without the locale prefix. */
function sitePaths(): array
{
    return ['', 'products', 'quote', 'about', 'quality', 'logistics', 'markets', 'contact', 'legal/privacy', 'legal/terms'];
}

/** Create a staff user with the given role. */
function staff(string $role = 'owner'): User
{
    (new RolesSeeder)->run();

    return tap(User::factory()->create(), fn ($user) => $user->assignRole($role));
}

/** The driver app and the merchant page switched on, with WhatsApp's API ready to be faked. */
function openPhoneLogin(): void
{
    config([
        'sarh.features.driver_app' => true,
        'sarh.features.client_portal' => true,
        'sarh.phone_login.channel' => 'whatsapp',
        'sarh.whatsapp.phone_number_id' => '1000',
        'sarh.whatsapp.token' => 'test-token',
    ]);
    Http::preventStrayRequests();
    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.test']]])]);
}

/** An approved driver who can take this load: its product, its country and an available truck. */
function driverFor(Load $load, array $with = []): Driver
{
    $driver = Driver::factory()->complete(DriverStatus::Approved)->create(['is_available' => true, ...$with]);
    $driver->products()->sync([$load->product_id]);

    return $driver->load('user');
}

/** What the driver does in the app. */
function asDriver(Driver $driver, ?string $key = null): Origin
{
    return new Origin($driver->user, Source::App, $key);
}

/** Someone who works for this company and has confirmed their phone, signed in. */
function asPartner(Organization $company): User
{
    $user = User::factory()->create(['email' => null, 'password' => null, 'phone_e164' => '+96279'.fake()->unique()->numerify('0######')]);
    $user->forceFill(['phone_verified_at' => now()])->save();
    $company->users()->attach($user);
    test()->actingAs($user);

    return $user;
}

/** The reason a rule gives for saying no, or null when it does not. */
function refusal(Closure $do): ?Refusal
{
    try {
        $do();
    } catch (Refused $refused) {
        return $refused->reason;
    }

    return null;
}

/** Photos of papers are "read" by a stand-in; the queue runs at once (phpunit.xml). */
function fakePaperReader(): FakePaperReader
{
    return tap(new FakePaperReader, fn (FakePaperReader $reader) => app()->instance(PaperReader::class, $reader));
}

/** The code in the last WhatsApp message. */
function sentCode(): string
{
    return (string) Http::recorded()->last()[0]->data()['template']['components'][0]['parameters'][0]['text'];
}

/** The code in something the bot said. */
function chatCode(string $text): string
{
    return preg_match('/^\*(\d{6})\*$/mu', $text, $found) ? $found[1] : '';
}

/** Crude oil is hidden on the site and in the bot until it is ticked in Settings › Sales (ADR 0025). */
function sellCrudeOil(): void
{
    app(SalesSettings::class)->fill(['products_sold' => array_column(ProductFamily::cases(), 'value')])->save();
}

/** The demo catalogue, all published; with photos, the bitumen pages get real ones. */
function demoCatalogue(bool $photos = false): Product
{
    test()->seed([ReferenceDataSeeder::class, DemoCatalogueSeeder::class]);
    Product::query()->update(['is_published' => true]);
    $grade = Product::query()->where('slug', '60-70')->firstOrFail();

    if ($photos) {
        $caption = ['caption' => ['ar' => 'صورة مؤقتة حتى جلسة التصوير', 'en' => 'Placeholder until the photo shoot'], 'alt' => ['ar' => 'صورة مؤقتة', 'en' => 'Placeholder image']];

        foreach (ProductCategory::all() as $category) {
            $category->addMedia(resource_path('images/source/'.($category->slug === 'sulfur' ? 'placeholder-sulfur' : 'placeholder-horizon').'.jpg'))
                ->preservingOriginal()->withCustomProperties($caption)->toMediaCollection('hero');
        }

        foreach (['placeholder-horizon' => 'product', 'placeholder-sulfur' => 'loading'] as $image => $shot) {
            $grade->addMedia(resource_path("images/source/{$image}.jpg"))
                ->preservingOriginal()->withCustomProperties([...$caption, 'shot_type' => $shot])->toMediaCollection('gallery');
        }
    }

    return $grade;
}

/**
 * JavaScript for browser tests: scroll to the bottom and back so lazy images load and
 * reveals and counters run before a full-page screenshot. Wait about 2 s after it.
 * Sections far from the screen are not rendered (content-visibility: auto, ADR 0007), so
 * the screenshot would show them empty: they are all rendered first.
 */
function scrollThrough(): string
{
    return '(async () => { document.head.insertAdjacentHTML("beforeend", "<style>main > [data-section] { content-visibility: visible !important; }</style>"); for (let y = 0; y < document.body.scrollHeight; y += 500) { window.scrollTo(0, y); await new Promise((r) => setTimeout(r, 40)); } window.scrollTo(0, 0); })()';
}

/**
 * Uploaded files go to a temporary disk in every test, never to storage/app/public/media,
 * where the development photos live. A test-only route serves it so browser tests
 * can show the photos.
 */
function fakeMediaDisk(): void
{
    Storage::fake('media', ['url' => '/__test-storage', 'visibility' => 'public']);

    Route::get('__test-storage/{path}', fn (string $path) => Storage::disk('media')->response($path))
        ->where('path', '.*');
}

/**
 * The manufacturer's row for a trip, right in every way: the trip is loaded.
 *
 * @param  array<string, mixed>  $change
 */
function giveCertificate(Shipment $trip, array $change = []): LoadingCertificate
{
    $facts = new CertificateFacts(...[
        'number' => 'TEST-'.$trip->id, 'issuedOn' => now('Asia/Baghdad')->toDateString(), 'netKg' => $trip->planned_kg, ...$change,
    ]);

    return app(RecordCertificate::class)($trip, $facts, CertificateBasis::Manufacturer, new Origin(User::factory()->create(), Source::Excel));
}

/**
 * The drivers' loyalty program, open or not.
 *
 * @param  array<string, mixed>  $change
 */
function loyaltyProgram(bool $open = true, array $change = []): LoyaltySettings
{
    $settings = app(LoyaltySettings::class);

    foreach (['is_open' => $open, ...$change] as $name => $value) {
        $settings->{$name} = $value;
    }

    return $settings->save();
}

/** Closed trips from the past: they count for the level. */
function pastTrips(Driver $driver, int $count, int $monthsAgo = 1): void
{
    Shipment::factory()->count($count)->driven(ShipmentStatus::Closed, $driver)->create(['closed_at' => now()->subMonths($monthsAgo)]);
}

/** A border crossing, and a truck that leaves the country there. */
function borderTrip(ShipmentStatus $status = ShipmentStatus::Loaded, array $with = [], ?Driver $driver = null): Shipment
{
    $border = Site::query()->firstWhere('type', SiteType::Border) ?? Site::factory()->create(['type' => SiteType::Border, 'name' => 'منفذ طريبيل التجريبي', 'city' => 'الرطبة']);

    return Shipment::factory()->driven($status, $driver)->create(['border_site_id' => $border->id, ...$with]);
}

/** Its customs file, opened by our staff; with a broker when one is given. */
function customsFile(?Shipment $trip = null, ?Organization $broker = null): CustomsClearance
{
    $trip ??= borderTrip();
    $clearance = app(OpenClearance::class)($trip, $trip->border, Origin::staff(User::factory()->create()));
    $broker && $clearance->update(['broker_id' => $broker->id]);

    return $clearance->refresh();
}

/** A customs broker's company. */
function broker(array $with = []): Organization
{
    return Organization::factory()->create(['type' => OrganizationType::Broker, 'name' => 'مكتب التخليص التجريبي', ...$with]);
}

/** @param array<string, mixed> $change */
function customsSettings(array $change): void
{
    $settings = app(CustomsSettings::class);
    foreach ($change as $name => $value) {
        $settings->{$name} = $value;
    }
    $settings->save();
}

/** A PDF small enough to write by hand. */
function pdf(string $name = 'paper.pdf'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF");
}

/** A photo of one of the driver's own papers, in their file. */
function driverPhoto(Driver $driver, DriverDocument $document): void
{
    $driver->addMedia(UploadedFile::fake()->image('photo.jpg', 900, 600))->toMediaCollection($document->value);
    $driver->unsetRelation('media');
}

/** The address of the driver app. */
function driverPath(string $locale): string
{
    return $locale === 'ar' ? '/driver' : '/driver/en';
}

/** Opens the app at a place in it, from cold. The browser plugin drops the part after #, so the page sets it. */
function driverAt(string $hash, string $locale = 'ar', mixed $page = null): mixed
{
    $page ??= visit(driverPath($locale))->resize(390, 844);
    $page->script("location.hash = '{$hash}'; location.reload()");

    return $page->wait(2);
}

/** The phone loses its internet, until phoneOnline(). The page must have loaded before. */
function phoneOffline(mixed $page): mixed
{
    $page->script('(() => { window.realFetch ??= window.fetch; window.fetch = () => Promise.reject(new TypeError("offline")); window.dispatchEvent(new Event("offline")); })()');

    return $page;
}

function phoneOnline(mixed $page): mixed
{
    $page->script('(() => { window.fetch = window.realFetch; window.dispatchEvent(new Event("online")); })()');

    return $page;
}

/** Every page is checked on a desktop and on a phone, for accessibility and for scrolling sideways. */
function partnerScreen(mixed $page, string $name): void
{
    foreach (['desktop' => [1440, 900], 'mobile' => [390, 844]] as $device => [$width, $height]) {
        $page->resize($width, $height)->script('window.scrollTo({ top: 0, behavior: "instant" })');
        $page->wait(0.4)->assertNoJavaScriptErrors()->assertNoAccessibilityIssues(2)
            ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)->screenshot(true, "{$name}-{$device}");
    }
}

/** Axe on the screen as it stands, without motion. */
function driverScreen(mixed $page, string $name): mixed
{
    $page->script('window.scrollTo(0, 0); document.activeElement?.blur()');
    $page->screenshot(true, $name);

    return $page->assertNoAccessibilityIssues(2)->assertNoJavaScriptErrors()
        ->assertScript('document.documentElement.scrollWidth <= innerWidth', true);
}

/** Changes some of the bot's settings. */
function botSettings(array $values): void
{
    app(BotSettings::class)->fill($values)->save();
}

/** The drivers' bot switched on, with Meta's API and the paper reader played by stand-ins. */
function openWhatsAppBot(): FakePaperReader
{
    openPhoneLogin();
    config(['sarh.features.whatsapp_bot' => true, 'sarh.whatsapp.app_secret' => 'test-secret', 'sarh.whatsapp.verify_token' => 'test-verify']);
    Storage::fake(Driver::DISK);
    test()->botHeard = 0;
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake([
        'graph.facebook.com/*/messages' => fn () => Http::response(['messages' => [['id' => 'wamid.out.'.Str::ulid()]]]),
        'graph.facebook.com/*/photo-*' => Http::response(['url' => 'https://lookaside.fbsbx.com/photo', 'file_size' => 1000]),
        'lookaside.fbsbx.com/*' => fn () => Http::response((string) UploadedFile::fake()->image('paper.jpg', 900, 1200)->getContent()),
    ]);

    return fakePaperReader();
}

/**
 * Meta delivers something from a driver's phone, signed like the real thing.
 *
 * @param  array<string, mixed>  $message
 */
function fromWhatsApp(array $message, string $phone = '9647700000001', ?string $id = null): TestResponse
{
    $sender = $phone === '' ? [] : ['from' => $phone];

    return webhook(['messages' => [[...$sender, 'id' => $id ?? 'wamid.in.'.Str::ulid(), 'timestamp' => (string) now()->timestamp, ...$message]]]);
}

/** @param array<string, mixed> $value */
function webhook(array $value, string $number = '1000', ?string $secret = 'test-secret'): TestResponse
{
    $body = (string) json_encode(['object' => 'whatsapp_business_account', 'entry' => [['id' => '1', 'changes' => [['field' => 'messages', 'value' => ['metadata' => ['phone_number_id' => $number], ...$value]]]]]]);

    return test()->call('POST', '/webhooks/whatsapp', server: ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, (string) $secret)], content: $body);
}

function writes(string $text, string $phone = '9647700000001'): TestResponse
{
    return fromWhatsApp(['type' => 'text', 'text' => ['body' => $text]], $phone);
}

function taps(string $button, string $phone = '9647700000001'): TestResponse
{
    return fromWhatsApp(['type' => 'interactive', 'interactive' => ['type' => 'button_reply', 'button_reply' => ['id' => $button, 'title' => '…']]], $phone);
}

/** The greeting of someone new with an Iraqi number, which also says how to register a factory (ADR 0031) and change the language (ADR 0022). */
function welcomeText(): string
{
    return __('bot.welcome')."\n\n".__('bot.guide.offer')."\n\n".__('bot.factory.offer')."\n\n".__('bot.other_language');
}

/** A photo. Someone new has first said that they are a driver, and that answer is not looked at. */
function sendsPhoto(string $phone = '9647700000001', string $photo = 'photo-1'): TestResponse
{
    if (! WhatsAppConversation::query()->where('phone_e164', "+{$phone}")->exists() && ! User::query()->where('phone_e164', "+{$phone}")->exists()) {
        taps('buy.driver', $phone);
        test()->botHeard++;
    }

    return fromWhatsApp(['type' => 'image', 'image' => ['id' => $photo, 'mime_type' => 'image/jpeg']], $phone);
}

/** The key that the buttons about a photo carry. */
function photoKey(string $photo = 'photo-1'): string
{
    return substr(sha1($photo), 0, 8);
}

/**
 * What the bot sent since the last call, as text and button ids.
 *
 * @return list<array{text: string, buttons: list<string>, raw: array<string, mixed>}>
 */
function botSaid(): array
{
    $sent = Http::recorded(fn ($request) => str_ends_with($request->url(), '/messages') && isset($request->data()['type']))->map(fn (array $pair) => $pair[0]->data())->values()->all();
    $new = array_slice($sent, test()->botHeard);
    test()->botHeard = count($sent);

    return array_map(function (array $message): array {
        $action = $message['interactive']['action'] ?? [];

        return [
            'text' => $message['interactive']['body']['text'] ?? $message['text']['body'] ?? $message['image']['caption'] ?? $message['template']['name'] ?? '',
            'buttons' => [...array_column(array_column($action['buttons'] ?? [], 'reply'), 'id'), ...array_column($action['sections'][0]['rows'] ?? [], 'id')],
            'raw' => $message,
        ];
    }, $new);
}

/** The bot's only answer to what was just sent. @return array{text: string, buttons: list<string>, raw: array<string, mixed>} */
function botAnswer(): array
{
    $said = botSaid();
    expect($said)->toHaveCount(1);

    return $said[0];
}

/** Someone of the staff who may open every admin page of the role, with two-factor sign-in where it is asked. */
function operator(string $role): User
{
    $user = staff($role);

    if (in_array($role, config('sarh.mfa_required_roles'), true)) {
        $user->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
    }

    return $user;
}

/** The live site when storage/app is only the container's own disk (ADR 0008). Put StorageVolume::$mounts back afterwards. */
function withoutVolume(): void
{
    file_put_contents(StorageVolume::$mounts = (string) tempnam(sys_get_temp_dir(), 'mounts'), "overlay / overlay rw 0 0\n");
    app()->detectEnvironment(fn () => 'production');
}
