<?php

use App\Filament\Pages\Backups;
use App\Models\WhatsAppMessage;
use App\Notifications\DriverNews;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;
use Spatie\Health\Commands\RunHealthChecksCommand;
use Spatie\Health\Commands\ScheduleCheckHeartbeatCommand;

/*
| The schedule, run by `php artisan schedule:work` in the app container (docker/
| supervisord.conf). Times are Baghdad time. onOneServer: during a rolling update the old
| and the new container both run a scheduler for a few seconds; the Redis lock keeps one.
*/

$tz = 'Asia/Baghdad';

// Health: results for the admin dashboard, and an e-mail when something fails (ADR 0008).
Schedule::command(ScheduleCheckHeartbeatCommand::class)->everyMinute();
Schedule::command(RunHealthChecksCommand::class)->everyMinute()->onOneServer();
Schedule::command('horizon:snapshot')->everyFiveMinutes()->onOneServer();

// Loads open and close on time, and a place nobody answered for goes to the next driver (ADR 0012).
Schedule::command('loads:tick')->everyMinute()->onOneServer()->withoutOverlapping(5);

// A certificate photo whose reading was lost goes to a person (ADR 0013); the office hears of late trucks (ADR 0015).
Schedule::command('trips:tick')->everyFiveMinutes()->onOneServer()->withoutOverlapping(10);

// Backups: the database and the uploaded files, encrypted, off the server (config/backup.php).
Schedule::command('backup:clean')->dailyAt('01:30')->timezone($tz)->onOneServer();
Schedule::command('backup:run')->dailyAt('02:00')->timezone($tz)->onOneServer()->withoutOverlapping(120);
Schedule::command('backup:monitor')->dailyAt('09:00')->timezone($tz)->onOneServer();

// "Back up now" in the admin (App\Filament\Pages\Backups): starts within a minute, in the
// background, with no time limit. Cache::pull lets only one scheduler take the request.
Schedule::command('backup:run')->everyMinute()->name('backup:requested')
    ->when(fn (): bool => Cache::pull(Backups::REQUEST_KEY) !== null)
    ->runInBackground()->withoutOverlapping(120)->onOneServer();

// The WhatsApp bot (ADR 0011): what a dead worker left behind, and texts older than 90 days.
Schedule::command('whatsapp:retry')->everyMinute()->onOneServer()->withoutOverlapping(10)
    ->when(fn (): bool => (bool) config('sarh.features.whatsapp_bot'));
Schedule::command('whatsapp:loads')->everyFiveMinutes()->onOneServer()->withoutOverlapping(10)
    ->when(fn (): bool => (bool) config('sarh.features.whatsapp_bot'));
Schedule::command('whatsapp:remind')->dailyAt('17:00')->timezone($tz)->onOneServer()
    ->when(fn (): bool => (bool) config('sarh.features.whatsapp_bot'));
Schedule::call(fn (): int => WhatsAppMessage::forgetOldTexts())->name('whatsapp:forget')->dailyAt('03:40')->timezone($tz)->onOneServer();

// Papers that run out soon, told in the morning (ADR 0015).
Schedule::command('drivers:remind')->dailyAt('09:15')->timezone($tz)->onOneServer();

// Points of trips that were closed while the queue was down (ADR 0017).
Schedule::command('loyalty:count')->dailyAt('04:10')->timezone($tz)->onOneServer();

// What drivers were told half a year ago.
Schedule::call(fn () => DatabaseNotification::query()->where('type', DriverNews::class)->where('created_at', '<', now()->subDays(180))->delete())
    ->name('news:forget')->dailyAt('03:45')->timezone($tz)->onOneServer();

// Where trucks were, 90 days after their trip (ADR 0014).
Schedule::command('trips:forget')->dailyAt('03:35')->timezone($tz)->onOneServer();

// Housekeeping.
Schedule::command('model:prune')->dailyAt('03:30')->timezone($tz)->onOneServer();
Schedule::command('activitylog:clean')->weeklyOn(5, '04:00')->timezone($tz)->onOneServer();
