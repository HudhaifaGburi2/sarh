<?php

namespace App\Listeners;

use App\Customs\MoveClearance;
use App\Customs\OpenClearance;
use App\Customs\PassBorder;
use App\Enums\ClearanceStatus;
use App\Enums\ShipmentStatus;
use App\Events\ClearanceMoved;
use App\Events\PlaceTaken;
use App\Events\ShipmentMoved;
use App\Models\CustomsClearance;
use App\Models\Shipment;
use App\Support\Origin;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Keeps trips and customs together (ADR 0018), so neither has to know the other: a truck that
 * goes across a border gets its file with its driver, and goes on once it is cleared.
 */
class FollowCustoms implements ShouldQueue
{
    public function __construct(private readonly OpenClearance $open, private readonly MoveClearance $move, private readonly PassBorder $pass) {}

    public function handlePlaceTaken(PlaceTaken $event): void
    {
        $this->openFor($event->place->shipment);
    }

    public function handleShipmentMoved(ShipmentMoved $event): void
    {
        $trip = $event->shipment;

        match ($event->event->to_status) {
            ShipmentStatus::Assigned => $this->openFor($trip),
            ShipmentStatus::AtBorder => ($this->pass)($trip),
            ShipmentStatus::Cancelled => $trip->clearances()->open()->get()->each(fn (CustomsClearance $clearance) => $this->move->cancel($clearance, Origin::system())),
            default => null,
        };
    }

    public function handleClearanceMoved(ClearanceMoved $event): void
    {
        if ($event->clearance->status === ClearanceStatus::Cleared) {
            ($this->pass)($event->clearance->shipment);
        }
    }

    private function openFor(?Shipment $trip): void
    {
        $trip = $trip?->loadMissing(['border', 'loadingSite', 'destination']);

        if ($trip?->border && $trip->crossesBorder() && $trip->status->isLive()) {
            ($this->open)($trip, $trip->border, Origin::system());
        }
    }
}
