<?php

/*
 * One of several people pressing at the same moment (LoadRaceTest): its own process and its
 * own database connection. Prints one word for each driver: taken, or the reason it was refused.
 *
 * php take-place.php <load id> <start, unix time> <key or -> <driver id>... (or cancel-order)
 */

use App\Enums\Source;
use App\Loads\AcceptLoad;
use App\Models\Driver;
use App\Models\Load;
use App\Orders\RunOrder;
use App\Support\Origin;
use App\Support\Refused;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';
(require __DIR__.'/../../bootstrap/app.php')->make(Kernel::class)->bootstrap();

[, $loadId, $start, $key] = $argv;
$load = Load::query()->findOrFail($loadId);
$drivers = Driver::query()->with('user')->findMany(array_slice($argv, 4));

time_sleep_until((float) $start);

// Our staff call the order off in the same second.
if ($argv[4] === 'cancel-order') {
    app(RunOrder::class)->cancel($load->order, new Origin(null, Source::Admin), 'test');
    echo 'cancelled'.PHP_EOL;
    exit;
}

foreach ($drivers as $driver) {
    try {
        $place = app(AcceptLoad::class)($load, $driver, new Origin($driver->user, Source::App, $key === '-' ? null : $key));
        echo $place->status->value.PHP_EOL;
    } catch (Refused $refused) {
        echo $refused->reason->value.PHP_EOL;
    }
}
