<?php

namespace App\Providers;

use App\Health\MissingFilesCheck;
use App\Health\StorageVolumeCheck;
use App\WhatsApp\BotHealthCheck;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\ServiceProvider;
use Spatie\Health\Checks\Check;
use Spatie\Health\Checks\Checks\BackupsCheck;
use Spatie\Health\Checks\Checks\CacheCheck;
use Spatie\Health\Checks\Checks\DatabaseCheck;
use Spatie\Health\Checks\Checks\DebugModeCheck;
use Spatie\Health\Checks\Checks\EnvironmentCheck;
use Spatie\Health\Checks\Checks\HorizonCheck;
use Spatie\Health\Checks\Checks\OptimizedAppCheck;
use Spatie\Health\Checks\Checks\RedisCheck;
use Spatie\Health\Checks\Checks\ScheduleCheck;
use Spatie\Health\Checks\Checks\UsedDiskSpaceCheck;
use Spatie\Health\Health;

/**
 * Running the site in production (ADR 0008): what the container's health check asks of
 * /up, and the checks behind the admin's server health panel and the alert e-mails.
 */
class OperationsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // /up answers 500 when the database or Redis cannot be reached, so Coolify keeps
        // the previous container and the uptime monitor raises the alarm.
        Event::listen(DiagnosingHealth::class, function (): void {
            DB::connection()->getPdo();

            if (in_array('redis', [config('cache.default'), config('queue.default'), config('session.driver')], true)) {
                Redis::connection()->ping();
            }
        });

        // The checks run from the console (the scheduler) and from "Check now" in the admin,
        // which registers them itself (ServerHealth): building the backup disks' S3 clients
        // has no place in every page request.
        if ($this->app->runningInConsole()) {
            self::registerChecks();
        }
    }

    public static function registerChecks(): void
    {
        $health = app(Health::class);

        if ($health->registeredChecks()->isEmpty()) {
            $health->checks(self::checks());
        }
    }

    /** @return list<Check> */
    public static function checks(): array
    {
        $checks = [
            UsedDiskSpaceCheck::new()
                ->filesystemName(storage_path('app'))
                ->warnWhenUsedSpaceIsAbovePercentage(75)
                ->failWhenUsedSpaceIsAbovePercentage(90),
            DatabaseCheck::new(),
            RedisCheck::new(),
            CacheCheck::new(),
            HorizonCheck::new(),
            ScheduleCheck::new()->heartbeatMaxAgeInMinutes(3),
            DebugModeCheck::new(),
            EnvironmentCheck::new(),
            // Config and events are cached on start; routes use route:trans:cache (ADR 0001).
            OptimizedAppCheck::new()->checkConfig()->checkEvents(),
        ];

        if (config('sarh.features.whatsapp_bot')) {
            $checks[] = BotHealthCheck::new()->name('WhatsApp');
        }

        // Last night's backup, on every disk it goes to (config/backup.php).
        foreach (config('backup.backup.destination.disks') as $disk) {
            $checks[] = BackupsCheck::new()
                ->name('Backups:'.$disk)
                ->onDisk($disk)
                // On a disk, the folder the zips are in (not a glob).
                ->locatedAt(config('backup.backup.name'))
                ->youngestBackShouldHaveBeenMadeBefore(now()->subHours(26));
        }

        $checks[] = StorageVolumeCheck::new();
        $checks[] = MissingFilesCheck::new();

        return $checks;
    }
}
