<?php

namespace App\Shipments;

use App\Enums\Refusal;
use App\Enums\ShipmentEventType;
use App\Enums\ShipmentStatus;
use App\Events\DeliveryConfirmed;
use App\Models\Shipment;
use App\Support\Once;
use App\Support\Origin;
use App\Support\Refused;
use App\Support\Weight;

/** What arrived: the weight at the customer and whether the seals were whole. Then the trip can be closed. */
final class ConfirmDelivery
{
    public function __construct(private readonly MoveShipment $move) {}

    /**
     * Staff may put it right until the trip is closed.
     *
     * @param  int|null  $receivedKg  null when nobody weighed it
     *
     * @throws Refused
     */
    public function __invoke(Shipment $shipment, Origin $by, ?int $receivedKg, ?bool $sealsIntact, ?string $note = null): Shipment
    {
        return Once::run($by, 'shipment.delivery', function () use ($shipment, $by, $receivedKg, $sealsIntact, $note): Shipment {
            $shipment = Shipment::query()->with(['certificate', 'weighSlip', 'loadingSite', 'destination'])->lockForUpdate()->findOrFail($shipment->id);

            if (! in_array($shipment->status, [ShipmentStatus::Arrived, ShipmentStatus::Delivered], true)) {
                throw new Refused(Refusal::WrongStep, ['status' => $shipment->status->getLabel()]);
            }
            if ($shipment->delivery_confirmed_at && ! $by->isStaff()) {
                throw new Refused(Refusal::DeliveryDone);
            }
            if ($shipment->status === ShipmentStatus::Arrived) {
                $shipment = ($this->move)($shipment, ShipmentStatus::Delivered, $by->step())->loadMissing(['certificate', 'weighSlip']);
            }

            $shipment->update([
                'received_kg' => $receivedKg, 'seals_intact' => $sealsIntact, 'delivery_note' => $note,
                'delivery_confirmed_at' => $by->at, 'delivery_confirmed_by' => $by->user?->id,
            ]);
            Journal::write($shipment, ShipmentEventType::Delivery, $by, ['note' => self::summary($shipment)]);
            DeliveryConfirmed::dispatch($shipment);

            return $shipment;
        });
    }

    /** "33.9 طن · النقص 100 كغم (0.3%) · السيلات سليمة" */
    private static function summary(Shipment $shipment): string
    {
        $shortage = $shipment->shortageKg();

        return mb_substr(implode(' · ', array_filter([
            $shipment->received_kg === null ? __('shipments.delivery.not_weighed', [], 'ar') : Weight::label($shipment->received_kg, 'ar'),
            $shortage > 0 ? __('shipments.delivery.shortage', ['kg' => number_format($shortage), 'percent' => $shipment->shortagePercent()], 'ar') : null,
            $shipment->seals_intact === null ? null : __('shipments.delivery.seals_'.($shipment->seals_intact ? 'intact' : 'broken'), [], 'ar'),
            $shipment->delivery_note,
        ])), 0, 500);
    }
}
