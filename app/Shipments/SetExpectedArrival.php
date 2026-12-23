<?php

namespace App\Shipments;

use App\Enums\Refusal;
use App\Enums\ShipmentEventType;
use App\Enums\ShipmentStatus;
use App\Models\Shipment;
use App\Support\Once;
use App\Support\Origin;
use App\Support\Refused;
use Carbon\CarbonInterface;

/** Staff say when a truck will be at the customer, or take it back (null). */
final class SetExpectedArrival
{
    /** @throws Refused once the truck is there, or the trip is over */
    public function __invoke(Shipment $shipment, ?CarbonInterface $day, Origin $by): Shipment
    {
        return Once::run($by, 'shipment.expected', function () use ($shipment, $day, $by): Shipment {
            $shipment = Shipment::query()->lockForUpdate()->findOrFail($shipment->id);

            if ($shipment->status === ShipmentStatus::Arrived || ! ($shipment->status->isLive() || $shipment->status === ShipmentStatus::Planned)) {
                throw new Refused(Refusal::WrongStep, ['status' => $shipment->status->getLabel()]);
            }

            $shipment->fill(['expected_on' => $day?->toDateString()]);

            if ($shipment->isDirty('expected_on')) {
                $shipment->save();
                Journal::write($shipment, ShipmentEventType::Expected, $by, ['note' => $day?->toDateString()]);
            }

            return $shipment;
        });
    }
}
