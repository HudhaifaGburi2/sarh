<?php

use App\Filament\Pages\Backups;
use App\Filament\Widgets\ServerHealth;
use App\Models\User;
use App\Providers\OperationsServiceProvider;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Number;
use Livewire\Livewire;
use Spatie\Backup\Notifications\Notifications\BackupHasFailedNotification;
use Spatie\Backup\Notifications\Notifications\BackupWasSuccessfulNotification;
use Spatie\Health\Checks\Check;
use Spatie\Health\Checks\Result;
use Spatie\Health\Health;
use Spatie\Health\ResultStores\ResultStore;

/*
| Running the site: Horizon, health checks, backups and the schedule (ADR 0008).
*/

/** A staff member; owner and admin get two-factor sign-in set up, as the panel requires. */
function operator(string $role): User
{
    $user = staff($role);

    if (in_array($role, config('sarh.mfa_required_roles'), true)) {
        $user->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
    }

    return $user;
}

function scheduled(string $description): Event
{
    return collect(app(Schedule::class)->events())
        ->first(fn (Event $event): bool => $event->description === $description || str_contains($event->command ?? '', $description))
        ?? throw new RuntimeException("Nothing scheduled as {$description}");
}

it('opens Horizon to owners and admins who use two-factor sign-in, and no one else', function () {
    expect(Gate::forUser(null)->allows('viewHorizon'))->toBeFalse()
        ->and(Gate::forUser(operator('sales'))->allows('viewHorizon'))->toBeFalse()
        ->and(Gate::forUser(operator('editor'))->allows('viewHorizon'))->toBeFalse()
        ->and(Gate::forUser(staff('admin'))->allows('viewHorizon'))->toBeFalse()
        ->and(Gate::forUser(operator('admin'))->allows('viewHorizon'))->toBeTrue()
        ->and(Gate::forUser(operator('owner'))->allows('viewHorizon'))->toBeTrue();

    $this->get('/admin/horizon')->assertForbidden();
    $this->actingAs(operator('owner'))->get('/admin/horizon')->assertOk();
});

it('checks the server, the queue, the scheduler and every backup destination', function () {
    config([
        'backup.backup.destination.disks' => ['backups-s3', 'backups-offsite'],
        'filesystems.disks.backups-s3.bucket' => 'sarh-backups',
    ]);

    $names = collect(OperationsServiceProvider::checks())->map(fn (Check $check): string => $check->getName());

    expect($names->all())->toBe([
        'UsedDiskSpace', 'Database', 'Redis', 'Cache', 'Horizon', 'Schedule', 'DebugMode',
        'Environment', 'OptimizedApp', 'Backups:backups-s3', 'Backups:backups-offsite',
    ]);
});

it('registers the checks where they run: the console, and Check now in the admin', function () {
    $names = fn (iterable $checks): array => collect($checks)->map(fn (Check $check): string => $check->getName())->all();

    // Tests run in the console, as the scheduler does.
    expect($names(app(Health::class)->registeredChecks()))->toBe($names(OperationsServiceProvider::checks()));

    // Registering again adds nothing.
    OperationsServiceProvider::registerChecks();
    expect(app(Health::class)->registeredChecks())->toHaveCount(count(OperationsServiceProvider::checks()));
});

it('backs up every night at 2:00 Baghdad time, and checks the server every minute', function () {
    expect(scheduled('backup:run')->expression)->toBe('0 2 * * *')
        ->and(scheduled('backup:run')->timezone)->toBe('Asia/Baghdad')
        ->and(scheduled('backup:clean')->expression)->toBe('30 1 * * *')
        ->and(scheduled('health:check')->expression)->toBe('* * * * *')
        ->and(scheduled('health:schedule-check-heartbeat')->expression)->toBe('* * * * *');
});

it('runs a requested backup once, at the next minute', function () {
    $requested = scheduled('backup:requested');

    expect($requested->filtersPass(app()))->toBeFalse();

    Cache::put(Backups::REQUEST_KEY, 1, 600);
    expect($requested->filtersPass(app()))->toBeTrue()
        ->and($requested->filtersPass(app()))->toBeFalse();
});

it('sends backups to the disks in BACKUP_DISKS, encrypted, and mails only failures', function () {
    expect(config('backup.backup.destination.disks'))->toBe(['backups'])
        ->and(config('backup.backup.encryption'))->toBe('default')
        ->and(config('backup.backup.source.databases'))->toBe([config('database.default')])
        ->and(config('backup.notifications.notifications')[BackupHasFailedNotification::class])->toBe(['mail'])
        ->and(config('backup.notifications.notifications')[BackupWasSuccessfulNotification::class])->toBe([])
        ->and(config('filesystems.disks.backups-s3.use_path_style_endpoint'))->toBeTrue();
});

it('shows the latest health checks on the dashboard to owners and admins', function () {
    Storage::fake('local');
    app(ResultStore::class)->save(collect([
        Result::make('3%')->ok()->check(OperationsServiceProvider::checks()[1]),
        Result::make()->failed('No backups found')->check(OperationsServiceProvider::checks()[9]),
    ])->each(fn (Result $result) => $result->shortSummary($result->getShortSummary())));

    $this->actingAs(operator('admin'));
    Livewire::test(ServerHealth::class)
        ->assertSee(__('admin.health.title'))
        ->assertSee(__('admin.health.checks.Database'))
        ->assertSee(__('admin.health.checks.Backups', ['disk' => __('admin.backups.disks.backups')]))
        ->assertSee('No backups found')
        ->assertSee(__('admin.health.statuses.failed'));

    expect(ServerHealth::canView())->toBeTrue();
    $this->actingAs(operator('sales'));
    expect(ServerHealth::canView())->toBeFalse();
});

it('lists where backups go and starts one on request', function () {
    Storage::fake('backups');
    Storage::disk('backups')->put('sarh-alofuq/2026-12-20-23-00-00.zip', str_repeat('x', 2048));

    $this->actingAs(operator('owner'));
    $this->get(Backups::getUrl())->assertOk();

    Livewire::test(Backups::class)
        ->assertSee(__('admin.backups.disks.backups'))
        ->assertSee(__('admin.backups.local_only_title'))
        ->assertSee(Number::fileSize(2048, precision: 1))
        ->callAction('run')
        ->assertNotified(__('admin.backups.requested'));

    expect(Cache::has(Backups::REQUEST_KEY))->toBeTrue();
});

it('keeps the Backups page from other staff', function (string $role) {
    $this->actingAs(operator($role))->get(Backups::getUrl())->assertForbidden();
})->with(['sales', 'editor']);
