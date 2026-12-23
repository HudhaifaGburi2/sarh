<?php

namespace App\Listeners;

use App\Enums\ShipmentStatus;
use App\Events\ShipmentMoved;
use App\Loyalty\AwardTrip;
use Illuminate\Contracts\Queue\ShouldQueue;

/** The office closed a trip: its points are counted, also while the program is not open yet. */
class CountPoints implements ShouldQueue
{
    public function __construct(private readonly AwardTrip $award) {}

    public function shouldQueue(ShipmentMoved $event): bool
    {
        return $event->event->to_status === ShipmentStatus::Closed;
    }

    public function handle(ShipmentMoved $event): void
    {
        ($this->award)($event->shipment);
    }
}
