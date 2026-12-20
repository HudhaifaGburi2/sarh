<?php

use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use Database\Seeders\DemoCatalogueSeeder;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Pest\Browser\ServerManager;
use Pest\Browser\Support\Port;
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
