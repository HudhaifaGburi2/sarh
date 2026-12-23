<?php

/*
 * One of several people pressing at the same moment (LoadRaceTest): its own process and its
 * own database connection. Prints one word for each driver: taken, or the reason it was refused.
 *
 * php take-place.php <load id> <start, unix time> <key or -> <driver id>...
 */

use App\Enums\Source;
use App\Loads\AcceptLoad;
use App\Models\Driver;
use App\Models\Load;
use App\Support\Origin;
use App\Support\Refused;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';
(require __DIR__.'/../../bootstrap/app.php')->make(Kernel::class)->bootstrap();

[, $loadId, $start, $key] = $argv;
$load = Load::query()->findOrFail($loadId);
$drivers = Driver::query()->with('user')->findMany(array_slice($argv, 4));

time_sleep_until((float) $start);

foreach ($drivers as $driver) {
    try {
        $place = app(AcceptLoad::class)($load, $driver, new Origin($driver->user, Source::App, $key === '-' ? null : $key));
        echo $place->status->value.PHP_EOL;
    } catch (Refused $refused) {
        echo $refused->reason->value.PHP_EOL;
    }
}
