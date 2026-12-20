<?php

use Spatie\Backup\Notifications\Notifiable;
use Spatie\Backup\Notifications\Notifications\BackupHasFailedNotification;
use Spatie\Backup\Notifications\Notifications\BackupWasSuccessfulNotification;
use Spatie\Backup\Notifications\Notifications\CleanupHasFailedNotification;
use Spatie\Backup\Notifications\Notifications\CleanupWasSuccessfulNotification;
use Spatie\Backup\Notifications\Notifications\HealthyBackupWasFoundNotification;
use Spatie\Backup\Notifications\Notifications\UnhealthyBackupWasFoundNotification;
use Spatie\Backup\Tasks\Cleanup\Strategies\DefaultStrategy;
use Spatie\Backup\Tasks\Monitor\HealthChecks\MaximumAgeInDays;
use Spatie\Backup\Tasks\Monitor\HealthChecks\MaximumStorageInMegabytes;

/*
 * Nightly backups (spatie/laravel-backup): the database and every uploaded file, in one
 * encrypted zip, to each disk in BACKUP_DISKS (config/filesystems.php). Production sends
 * them off the server: Contabo Object Storage and a second provider. Schedule in
 * routes/console.php; restore steps in docs/RUNBOOK.md; reasons in ADR 0008.
 */
$disks = array_values(array_filter(array_map('trim', explode(',', (string) env('BACKUP_DISKS'))))) ?: ['backups'];

return [

    'backup' => [
        'name' => 'sarh-alofuq',

        'source' => [
            'files' => [
                // Photos, films, spec sheets (media disk) and private files. Renditions are
                // included so a restore needs no hours of image processing.
                'include' => [
                    storage_path('app/public/media'),
                    storage_path('app/private'),
                ],
                'exclude' => [
                    storage_path('app/private/livewire-tmp'),
                ],
                'follow_links' => false,
                'ignore_unreadable_directories' => false,
                'relative_path' => storage_path('app'),
            ],

            'databases' => [
                env('DB_CONNECTION', 'mariadb'),
            ],
        ],

        'database_dump_compressor' => null,
        'database_dump_file_timestamp_format' => null,
        'database_dump_filename_base' => 'database',
        'database_dump_file_extension' => '',

        'destination' => [
            'compression_method' => ZipArchive::CM_DEFAULT,
            'compression_level' => 6,
            'filename_prefix' => '',
            'disks' => $disks,
            // One provider down must not cost the copy on the other.
            'continue_on_failure' => true,
        ],

        'temporary_directory' => storage_path('app/backup-temp'),

        // AES-256. Keep this password outside the server too: without it, no restore.
        'password' => env('BACKUP_ARCHIVE_PASSWORD'),
        'encryption' => 'default',

        'verify_backup' => true,
        'tries' => 2,
        'retry_delay' => 60,
    ],

    // Only what needs someone's attention: no mail for a backup that worked. The package
    // expects every notification listed; an empty list sends nothing.
    'notifications' => [
        'notifications' => [
            BackupHasFailedNotification::class => ['mail'],
            UnhealthyBackupWasFoundNotification::class => ['mail'],
            CleanupHasFailedNotification::class => ['mail'],
            BackupWasSuccessfulNotification::class => [],
            HealthyBackupWasFoundNotification::class => [],
            CleanupWasSuccessfulNotification::class => [],
        ],

        'notifiable' => Notifiable::class,

        'mail' => [
            // PLACEHOLDER until SARH_OPS_EMAIL is set (config/sarh.php).
            'to' => env('SARH_OPS_EMAIL') ?: 'ops@'.env('SARH_DOMAIN', 'sarhalofuq.com'),
            'from' => [
                'address' => env('MAIL_FROM_ADDRESS', 'hello@example.com'),
                'name' => env('MAIL_FROM_NAME', env('APP_NAME', 'Sarh Al-Ofuq')),
            ],
        ],

        'slack' => ['webhook_url' => '', 'channel' => null, 'username' => null, 'icon' => null],
        'discord' => ['webhook_url' => '', 'username' => '', 'avatar_url' => ''],
        'webhook' => ['url' => ''],
    ],

    'log_channel' => null,

    // backup:monitor (daily) mails when a disk's newest backup is over a day old.
    'monitor_backups' => [
        [
            'name' => 'sarh-alofuq',
            'disks' => $disks,
            'health_checks' => [
                MaximumAgeInDays::class => 1,
                MaximumStorageInMegabytes::class => (int) env('BACKUP_MAX_STORAGE_MB', 100_000),
            ],
        ],
    ],

    // Seven nightly backups, then one a week for four weeks, then one a month for six months.
    'cleanup' => [
        'strategy' => DefaultStrategy::class,
        'default_strategy' => [
            'keep_all_backups_for_days' => 7,
            'keep_daily_backups_for_days' => 0,
            'keep_weekly_backups_for_weeks' => 4,
            'keep_monthly_backups_for_months' => 6,
            'keep_yearly_backups_for_years' => 0,
            'delete_oldest_backups_when_using_more_megabytes_than' => (int) env('BACKUP_MAX_STORAGE_MB', 100_000),
        ],
        'tries' => 1,
        'retry_delay' => 0,
    ],

];
