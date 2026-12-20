<?php

use App\Models\User;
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

/**
 * JavaScript for browser tests: scroll to the bottom and back so lazy images load and
 * reveals and counters run before a full-page screenshot. Wait about 2 s after it.
 */
function scrollThrough(): string
{
    return '(async () => { for (let y = 0; y < document.body.scrollHeight; y += 500) { window.scrollTo(0, y); await new Promise((r) => setTimeout(r, 40)); } window.scrollTo(0, 0); })()';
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
