<?php

namespace App\Shipments\Pay;

use App\Enums\Refusal;
use App\Enums\ShipmentEventType;
use App\Events\FeeChanged;
use App\Models\Shipment;
use App\Shipments\Journal;
use App\Support\Money;
use App\Support\Once;
use App\Support\Origin;
use App\Support\Refused;

/** A new fee for one trip, agreed with the driver: a longer wait, another road. */
final class ChangeFee
{
    /**
     * @param  numeric-string  $fee
     *
     * @throws Refused when it is less than was already paid, or in another currency
     */
    public function __invoke(Shipment $shipment, string $fee, string $currency, Origin $by, string $reason): Shipment
    {
        return Once::run($by, 'driver.fee', function () use ($shipment, $fee, $currency, $by, $reason): Shipment {
            $shipment = Shipment::query()->lockForUpdate()->findOrFail($shipment->id);
            if ($shipment->order?->bringsTrucks()) {
                throw new Refused(Refusal::TraderPays);
            }

            $before = Money::text($shipment->driver_fee, $shipment->driver_fee_currency);
            $hasPaid = bccomp($shipment->driver_paid, '0', 2) > 0;

            if (bccomp($fee, $shipment->driver_paid, 2) < 0 || ($hasPaid && $currency !== $shipment->driver_fee_currency)) {
                throw new Refused(Refusal::BelowPaid, ['paid' => Money::text($shipment->driver_paid, $shipment->driver_fee_currency)]);
            }

            $shipment->update(['driver_fee' => $fee, 'driver_fee_currency' => $currency]);
            PayDriver::settle($shipment);
            Journal::write($shipment, ShipmentEventType::Fee, $by, ['note' => mb_substr(implode(' ← ', array_filter([Money::text($fee, $currency), $before])).'. '.$reason, 0, 500)]);
            FeeChanged::dispatch($shipment);

            return $shipment;
        });
    }
}
