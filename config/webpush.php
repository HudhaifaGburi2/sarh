<?php

use NotificationChannels\WebPush\PushSubscription;

/*
| Notifications on drivers' phones (ADR 0015, docs/RUNBOOK.md 1.15). Off while the keys are
| empty. Make a pair once with `php artisan webpush:vapid --show`; a new pair silences every
| phone until its driver opens the app again.
*/
return [
    'vapid' => [
        'subject' => env('VAPID_SUBJECT') ?: 'mailto:'.(env('SARH_OPS_EMAIL') ?: 'ops@'.env('SARH_DOMAIN', 'sarhalofuq.com')),
        'public_key' => env('VAPID_PUBLIC_KEY'),
        'private_key' => env('VAPID_PRIVATE_KEY'),
        'pem_file' => null,
    ],
    'model' => PushSubscription::class,
    'table_name' => 'push_subscriptions',
    'database_connection' => env('DB_CONNECTION', 'mariadb'),
    'client_options' => ['timeout' => 15, 'allow_redirects' => false],
    'automatic_padding' => true,
];
