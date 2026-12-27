<?php

use App\Filament\Pages\Backups;
use App\Providers\OperationsServiceProvider;
use App\Support\StorageVolume;
use Illuminate\Support\Facades\Storage;
use Spatie\Health\Checks\Check;
use Spatie\Health\Checks\Result;
use Spatie\Health\ResultStores\ResultStore;

/*
| What owners and admins see of the server (ADR 0008): the health panel on the dashboard
| and Settings › Backups.
*/

function healthyServer(): void
{
    Storage::fake('local');
    $summaries = ['UsedDiskSpace' => '38%', 'Horizon' => 'Running', 'DebugMode' => 'false', 'Environment' => 'production'];

    app(ResultStore::class)->save(collect(OperationsServiceProvider::checks())->map(
        fn (Check $check): Result => Result::make()->check($check)->ok()->shortSummary($summaries[$check->getName()] ?? 'Ok'),
    ));
}

it('shows the server health and the backups to the owner', function (string $locale) {
    demoCatalogue();
    healthyServer();
    Storage::fake('backups');
    // Three nights' backups, the last one made at 02:00 Baghdad time.
    $last = now('Asia/Baghdad')->subHours(2)->setTime(2, 0, 2)->utc();
    $last = $last->isFuture() ? $last->subDay() : $last;
    foreach ([2, 1, 0] as $daysBefore) {
        Storage::disk('backups')->put('sarh-alofuq/'.$last->copy()->subDays($daysBefore)->format('Y-m-d-H-i-s').'.zip', str_repeat('x', 3_400_000));
    }

    $owner = staff('owner');
    $owner->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
    test()->actingAs($owner);
    if ($locale === 'en') {
        visit(route('filament.admin.language', 'en'))->assertScript('document.documentElement.lang', 'en');
    }

    // The health panel is the dashboard's last table, below the quotations.
    $toHealth = 'document.querySelector("#server-health").scrollIntoView({ block: "start" })';

    $page = visit('/admin')->resize(1440, 900)->wait(1.5)
        ->assertNoJavaScriptErrors()
        ->assertPresent('#server-health')
        ->assertSee(__('admin.health.title', [], $locale))
        ->assertSee(__('admin.health.checks.Database', [], $locale))
        ->assertSee(__('admin.health.statuses.ok', [], $locale));
    $page->script($toHealth);
    $page->wait(0.3)->screenshot(false, "admin-health-{$locale}-desktop");

    $page = visit('/admin')->resize(390, 844)->wait(1.5)->assertNoJavaScriptErrors();
    $page->script($toHealth);
    $page->wait(0.3)->screenshot(false, "admin-health-{$locale}-mobile");

    visit(Backups::getUrl())->resize(1440, 900)->wait(1)
        ->assertNoJavaScriptErrors()
        ->assertSee(__('admin.backups.disks.backups', [], $locale))
        ->assertSee(__('admin.backups.local_only_title', [], $locale))
        ->assertPresent('#backups-local-only')
        ->screenshot(true, "admin-backups-{$locale}-desktop");

    $page = visit(Backups::getUrl())->resize(390, 844)->wait(1)->assertNoJavaScriptErrors();
    $page->screenshot(true, "admin-backups-{$locale}-mobile");

    $page = visit(Backups::getUrl())->resize(1440, 900)->wait(1)
        ->click('#backup-run')
        ->wait(0.8)
        ->assertSee(__('admin.backups.run_confirm', [], $locale));
    $page->screenshot(false, "admin-backups-{$locale}-confirm");
})->with(['ar', 'en']);

it('warns on every admin page while uploads would be lost', function (string $locale) {
    $owner = staff('owner');
    $owner->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
    test()->actingAs($owner);
    if ($locale === 'en') {
        visit(route('filament.admin.language', 'en'))->assertScript('document.documentElement.lang', 'en');
    }

    $mounts = StorageVolume::$mounts;
    file_put_contents(StorageVolume::$mounts = (string) tempnam(sys_get_temp_dir(), 'mounts'), "overlay / overlay rw 0 0\n");
    app()->detectEnvironment(fn () => 'production');

    try {
        foreach (['desktop' => [1440, 900], 'mobile' => [390, 844]] as $device => [$width, $height]) {
            visit('/admin/product-categories')->resize($width, $height)->wait(1)
                ->assertPresent('#no-volume')->assertSee(__('admin.no_volume.title', [], $locale))
                ->screenshot(false, "admin-no-volume-{$locale}-{$device}");
        }
    } finally {
        StorageVolume::$mounts = $mounts;
        app()->detectEnvironment(fn () => 'testing');
    }
})->with(['ar', 'en']);
