<?php

namespace App\Shipments\Pay;

use App\Models\DriverPayment;
use App\Models\Shipment;
use App\Support\Once;
use App\Support\Origin;

/** A payment that was written by mistake no longer counts. It stays in the list with the reason. */
final class VoidPayment
{
    public function __invoke(DriverPayment $payment, Origin $by, string $reason): DriverPayment
    {
        return Once::run($by, 'driver.pay.void', function () use ($payment, $by, $reason): DriverPayment {
            $shipment = Shipment::query()->lockForUpdate()->findOrFail($payment->shipment_id);
            $payment = DriverPayment::query()->findOrFail($payment->id);

            if (! $payment->isVoid()) {
                $payment->update(['voided_at' => $by->at, 'voided_by' => $by->user?->id, 'void_reason' => $reason]);
                PayDriver::settle($shipment);
            }

            return $payment;
        });
    }
}
