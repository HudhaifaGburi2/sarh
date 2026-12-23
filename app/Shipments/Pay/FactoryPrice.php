<?php

namespace App\Shipments\Pay;

use App\Enums\Refusal;
use App\Enums\ShipmentStatus;
use App\Models\Shipment;
use App\Support\Once;
use App\Support\Origin;
use App\Support\Refused;

/**
 * What we owe the factory for one truck: its price for a ton times the net weight of القبان,
 * less the iron and packing. It is known once our staff confirmed the weight.
 */
final class FactoryPrice
{
    /**
     * @param  numeric-string|null  $rate  dollars for one ton
     *
     * @throws Refused when more is taken off than was loaded
     */
    public function __invoke(Shipment $shipment, ?string $rate, int $lessKg, Origin $by): Shipment
    {
        return Once::run($by, 'factory.price', function () use ($shipment, $rate, $lessKg, $by): Shipment {
            $shipment = Shipment::query()->lockForUpdate()->findOrFail($shipment->id);

            if ($lessKg >= ($shipment->weighSlip?->isConfirmed() ? (int) $shipment->weighSlip->net_kg : $shipment->planned_kg)) {
                throw new Refused(Refusal::LessTooHeavy);
            }

            $before = $shipment->only(['factory_rate', 'factory_less_kg']);
            $shipment->update(['factory_rate' => $rate, 'factory_less_kg' => $lessKg]);
            self::settle($shipment);
            // Not in the trip's history, which a manufacturer's and a customer's page are made from.
            activity('factory_pay')->performedOn($shipment)->causedBy($by->user)->event('factory_price')
                ->withProperties(['old' => $before, 'attributes' => $shipment->only(['factory_rate', 'factory_less_kg', 'factory_due'])])->log('factory_price');

            return $shipment;
        });
    }

    /** On a locked shipment, after its price or its weight changed. */
    public static function settle(Shipment $shipment): void
    {
        $slip = $shipment->weighSlip()->first();
        $isKnown = $shipment->factory_rate !== null && $slip?->isConfirmed() && $shipment->status !== ShipmentStatus::Cancelled;

        $shipment->update(['factory_due' => $isKnown ? TonPay::amount($shipment->factory_rate, max(0, (int) $slip->net_kg - $shipment->factory_less_kg)) : null]);
    }
}
