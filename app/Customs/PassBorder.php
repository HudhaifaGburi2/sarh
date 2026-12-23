<?php

namespace App\Customs;

use App\Enums\ClearanceStatus;
use App\Enums\CustomsDirection;
use App\Enums\ShipmentStatus;
use App\Models\Shipment;
use App\Shipments\MoveShipment;
use App\Support\Origin;

/**
 * A truck that stands at the border goes on to "customs cleared" once its way out is cleared.
 * Papers done before it got there wait for it; a truck that already drove on is left alone.
 */
final class PassBorder
{
    public function __construct(private readonly MoveShipment $move) {}

    public function __invoke(Shipment $shipment): bool
    {
        $shipment = $shipment->refresh();
        $isCleared = $shipment->clearances()->where('direction', CustomsDirection::Export)->where('status', ClearanceStatus::Cleared)->exists();

        if ($shipment->status !== ShipmentStatus::AtBorder || ! $isCleared) {
            return false;
        }

        ($this->move)($shipment, ShipmentStatus::CustomsCleared, Origin::system());

        return true;
    }
}
