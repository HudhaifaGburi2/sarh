<?php

use App\Drivers\Reading\PaperReader;
use App\Enums\DriverStatus;
use App\Enums\Refusal;
use App\Enums\Source;
use App\Models\Driver;
use App\Models\Load;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use App\Support\Origin;
use App\Support\Refused;
use Database\Seeders\DemoCatalogueSeeder;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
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
        'sarh.phone_login.whatsapp.phone_number_id' => '1000',
        'sarh.phone_login.whatsapp.token' => 'test-token',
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

/** The address of the driver app. */
function driverPath(string $locale): string
{
    return $locale === 'ar' ? '/driver' : '/driver/en';
}

/** Axe on the screen as it stands, without motion. */
function driverScreen(mixed $page, string $name): mixed
{
    $page->script('window.scrollTo(0, 0); document.activeElement?.blur()');
    $page->screenshot(true, $name);

    return $page->assertNoAccessibilityIssues(2)->assertNoJavaScriptErrors()
        ->assertScript('document.documentElement.scrollWidth <= innerWidth', true);
}
