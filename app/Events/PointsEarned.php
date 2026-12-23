<?php

namespace App\Events;

use App\Models\Driver;
use App\Models\Shipment;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** A closed trip brought a driver points: their own trip, or the first one of a driver they invited. */
final class PointsEarned implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly Driver $driver, public readonly Shipment $trip, public readonly ?Driver $invited = null) {}
}
