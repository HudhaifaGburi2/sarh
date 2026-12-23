<?php

namespace App\Shipments;

use App\Enums\Refusal;
use App\Enums\ShipmentStatus;
use App\Loads\LeaveLoad;
use App\Models\Shipment;
use App\Support\Once;
use App\Support\Origin;
use App\Support\Refused;

/** Staff cancel a trip. When it came from a load, its place goes to the next driver waiting. */
final class CancelShipment
{
    public function __construct(private readonly LeaveLoad $leave) {}

    /** @throws Refused */
    public function __invoke(Shipment $shipment, Origin $by, string $reason): Shipment
    {
        if ($place = $shipment->place()->live()->first()) {
            ($this->leave)($place, $by, $reason);

            return $shipment->refresh();
        }

        return Once::run($by, 'shipment.cancel', function () use ($shipment, $by, $reason): Shipment {
            $shipment = Shipment::query()->lockForUpdate()->findOrFail($shipment->id);
            self::apply($shipment, $by, $reason);

            return $shipment;
        });
    }

    /** On a locked shipment. What was delivered stays delivered. */
    public static function apply(Shipment $shipment, Origin $by, ?string $reason): void
    {
        $from = $shipment->status;

        if ($from === ShipmentStatus::Cancelled) {
            return;
        }
        if (! $from->isLive() && $from !== ShipmentStatus::Planned) {
            throw new Refused(Refusal::TooLate);
        }

        $shipment->update(['status' => ShipmentStatus::Cancelled]);
        Journal::moved($shipment, $from, $by, $reason);
    }
}
