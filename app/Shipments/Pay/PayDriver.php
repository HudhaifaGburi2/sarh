<?php

namespace App\Shipments\Pay;

use App\Enums\PaymentMethod;
use App\Enums\Refusal;
use App\Events\DriverPaid;
use App\Models\DriverPayment;
use App\Models\Shipment;
use App\Support\Money;
use App\Support\Once;
use App\Support\Origin;
use App\Support\Refused;
use Carbon\CarbonInterface;

/**
 * Writes down money that was handed over: an advance, a part or the whole fee, at any time
 * after the trip has a driver. Never more than the fee.
 */
final class PayDriver
{
    /**
     * @param  numeric-string  $amount  in the trip's currency
     * @param  string|null  $currency  the one the person had in front of them, when somebody may have changed it since
     *
     * @throws Refused
     */
    public function __invoke(Shipment $shipment, string $amount, PaymentMethod $method, CarbonInterface $paidOn, Origin $by, ?string $reference = null, ?string $note = null, ?string $currency = null): DriverPayment
    {
        return Once::run($by, 'driver.pay', function () use ($shipment, $amount, $method, $paidOn, $by, $reference, $note, $currency): DriverPayment {
            $shipment = Shipment::query()->lockForUpdate()->findOrFail($shipment->id);

            if ($shipment->driver_id === null) {
                throw new Refused(Refusal::WrongStep, ['status' => $shipment->status->getLabel()]);
            }
            if ($shipment->driver_fee === null) {
                throw new Refused(Refusal::NoFee);
            }
            if ($currency !== null && $currency !== $shipment->driver_fee_currency) {
                throw new Refused(Refusal::OtherCurrency, ['currency' => $shipment->driver_fee_currency]);
            }
            if (bccomp($amount, $shipment->unpaid(), 2) > 0) {
                throw new Refused(Refusal::AboveFee, ['left' => Money::text($shipment->unpaid(), $shipment->driver_fee_currency)]);
            }

            $payment = DriverPayment::query()->create([
                'shipment_id' => $shipment->id, 'amount' => $amount, 'currency' => $shipment->driver_fee_currency, 'method' => $method,
                'reference' => $reference, 'note' => $note, 'paid_on' => $paidOn, 'source' => $by->source, 'created_by' => $by->user?->id,
            ]);
            self::settle($shipment);
            DriverPaid::dispatch($payment);

            return $payment;
        });
    }

    /** On a locked shipment, after a payment or the fee has changed. */
    public static function settle(Shipment $shipment): void
    {
        $paid = bcadd((string) DriverPayment::query()->whereBelongsTo($shipment)->counted()->sum('amount'), '0', 2);
        $isWhole = $shipment->driver_fee !== null && bccomp($paid, '0', 2) > 0 && bccomp($paid, $shipment->driver_fee, 2) >= 0;

        $shipment->update(['driver_paid' => $paid, 'driver_paid_at' => $isWhole ? $shipment->driver_paid_at ?? now() : null]);
    }
}
