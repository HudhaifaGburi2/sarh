<?php

namespace App\Loads;

use App\Enums\DriverStatus;
use App\Enums\Source;
use App\Models\Driver;
use App\Models\Load;
use App\Permits\Permits;
use App\Support\Origin;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\LazyCollection;

/** The drivers who could take a load right now. */
final class LoadDrivers
{
    /** @return LazyCollection<int, Driver> */
    public static function of(Load $load): LazyCollection
    {
        return Driver::query()->with(['user', 'vehicle', 'organization', 'products', 'privateDetails'])
            ->where('status', DriverStatus::Approved)->where('is_available', true)
            ->tap(fn (Builder $drivers) => Permits::candidates($drivers, $load))
            // Someone who has it, waits for it or gave it up knows of it.
            ->whereDoesntHave('places', fn (Builder $place) => $place->where('load_id', $load->id))
            ->lazyById(200)
            ->filter(fn (Driver $driver): bool => Eligibility::refusal($driver, $load, new Origin($driver->user, Source::App)) === null);
    }
}
