<?php

namespace App\Shipments\Pay;

use App\Enums\ShipmentEventType;
use App\Enums\ShipmentStatus;
use App\Events\FeeChanged;
use App\Models\Shipment;
use App\Shipments\Journal;
use App\Support\Money;
use App\Support\Origin;

/**
 * Pay by the ton: the price for one ton times the net weight of القبان, once our staff confirmed
 * it. Until then the fee is worked out from the planned weight, and is only an estimate.
 */
final class TonPay
{
    /**
     * @param  numeric-string  $rate  for one ton
     * @return numeric-string rounded to cents
     */
    public static function amount(string $rate, int $kg): string
    {
        return bcround(bcdiv(bcmul($rate, (string) $kg, 5), '1000', 5), 2);
    }

    /** On a locked shipment, after the weight was confirmed or corrected. */
    public static function weigh(Shipment $shipment, int $kg, bool $isCorrection, Origin $by): void
    {
        if ($shipment->driver_rate === null || $shipment->status === ShipmentStatus::Cancelled) {
            return;
        }

        $fee = self::amount($shipment->driver_rate, $kg);
        $hasChanged = $shipment->driver_fee === null || bccomp($fee, $shipment->driver_fee, 2) !== 0;
        $shipment->update(['driver_fee' => $fee]);
        PayDriver::settle($shipment);
        Journal::write($shipment, ShipmentEventType::Fee, $by, ['note' => sprintf('%s = %s × %s كغم', Money::isolated($fee, $shipment->driver_fee_currency), Money::isolated($shipment->driver_rate, $shipment->driver_fee_currency), number_format($kg))]);

        // The first weight only settles what the driver knew was an estimate.
        if ($isCorrection && $hasChanged) {
            FeeChanged::dispatch($shipment);
        }
    }
}
