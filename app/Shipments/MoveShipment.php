<?php

namespace App\Shipments;

use App\Enums\ShipmentPaperKind;
use App\Enums\ShipmentStatus;
use App\Models\Shipment;
use App\Support\Once;
use App\Support\Origin;
use App\Support\Position;
use App\Support\Refused;

/** Moves a trip to its next step: the driver's button, or staff by hand. */
final class MoveShipment
{
    /**
     * A step the trip has already passed changes nothing: a second tap, or a button on an old
     * message, simply gets the trip as it stands.
     *
     * @throws Refused
     */
    public function __invoke(Shipment $shipment, ShipmentStatus $to, Origin $by, ?Position $position = null, ?string $note = null): Shipment
    {
        return Once::run($by, 'shipment.move', function () use ($shipment, $to, $by, $position, $note): Shipment {
            $shipment = Shipment::query()->with(['loadingSite', 'destination', 'papers', 'certificate'])->lockForUpdate()->findOrFail($shipment->id);
            $from = $shipment->status;

            if ($from !== ShipmentStatus::Cancelled && ! $to->isAfter($from)) {
                return $shipment;
            }

            TripRules::assertMay($shipment, $to, $by);

            // Only another step holds it back: a note from the office says nothing about when this happened.
            if ($last = $shipment->events()->whereNotNull('to_status')->reorder()->latest('occurred_at')->latest('id')->first()) {
                $by = $by->notBefore($last->occurred_at);
            }

            $shipment->update([
                'status' => $to,
                ...match ($to) {
                    ShipmentStatus::Departed => ['departed_at' => $by->at],
                    ShipmentStatus::Delivered => ['delivered_at' => $by->at],
                    ShipmentStatus::Closed => ['closed_at' => $by->at],
                    default => [],
                },
            ]);
            if ($to === ShipmentStatus::Delivered && ! $shipment->paper(ShipmentPaperKind::Receipt)) {
                $note ??= __('shipments.delivery.no_receipt', [], 'ar');
            }

            Journal::moved($shipment, $from, $by, $note, $position);

            return $shipment;
        });
    }
}
