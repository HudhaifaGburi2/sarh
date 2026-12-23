<?php

namespace App\Shipments\Pay;

use App\Enums\PaymentMethod;
use App\Models\FactoryPayment;
use App\Models\Site;
use App\Support\Once;
use App\Support\Origin;
use Carbon\CarbonInterface;

/** Writes down dollars that were paid to a factory. It may be more than we owe: some are paid before loading. */
final class PayFactory
{
    /** @param numeric-string $amount */
    public function __invoke(Site $site, string $amount, PaymentMethod $method, CarbonInterface $paidOn, Origin $by, ?string $reference = null, ?string $note = null): FactoryPayment
    {
        return Once::run($by, 'factory.pay', fn (): FactoryPayment => FactoryPayment::query()->create([
            'site_id' => $site->id, 'amount' => $amount, 'method' => $method, 'reference' => $reference, 'note' => $note, 'paid_on' => $paidOn, 'created_by' => $by->user?->id,
        ]));
    }

    public function void(FactoryPayment $payment, Origin $by, string $reason): FactoryPayment
    {
        return Once::run($by, 'factory.pay.void', function () use ($payment, $by, $reason): FactoryPayment {
            $payment = FactoryPayment::query()->lockForUpdate()->findOrFail($payment->id);

            if (! $payment->isVoid()) {
                $payment->update(['voided_at' => $by->at, 'voided_by' => $by->user?->id, 'void_reason' => $reason]);
            }

            return $payment;
        });
    }
}
