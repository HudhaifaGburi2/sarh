<?php

namespace App\Events;

use App\Models\Shipment;
use App\Models\ShipmentEvent;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** A trip has a new status, cancelled included. $event says from what, to what, when and by whom. */
final class ShipmentMoved implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly Shipment $shipment, public readonly ShipmentEvent $event) {}
}
