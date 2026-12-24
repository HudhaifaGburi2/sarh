<?php

namespace App\Http\Resources;

use App\Enums\PaperState;
use App\Enums\PayState;
use App\Loads\GroupMessage;
use App\Models\DriverPayment;
use App\Models\Shipment;
use App\Shipments\Papers\TripPapers;
use App\Support\Weight;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One line of the driver's own history: a trip and how its pay stands.
 *
 * @mixin Shipment
 */
class PastTripResource extends JsonResource
{
    public const RELATIONS = ['product', 'destination', 'payments', 'papers', 'certificate', 'weighSlip', 'carrier'];

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Shipment $trip */
        $trip = $this->resource;
        $receipt = TripPapers::receipt($trip);

        return [
            'tracking_no' => $trip->tracking_no,
            'product' => $trip->product->localized('name')->text,
            'weight' => Weight::label($trip->loadedKg() ?? $trip->planned_kg),
            'to' => GroupMessage::place($trip->destination, app()->getLocale()),
            'date' => ($trip->delivered_at ?? $trip->assigned_at)?->toIso8601String(),
            'status' => ['value' => $trip->status->value, 'label' => $trip->status->label()],
            'receipt' => $receipt === PaperState::None ? null : ['state' => $receipt->value, 'text' => __("driver.pay.receipt.{$receipt->value}")],
            'pay' => $this->pay($trip),
        ];
    }

    /**
     * A company's truck: the company is paid, and what it gives the driver is between them.
     *
     * @return array<string, mixed>
     */
    private function pay(Shipment $trip): array
    {
        if ($trip->carrier) {
            return ['state' => 'company', 'text' => __('driver.pay.state.company', ['company' => $trip->carrier->name])];
        }

        $state = $trip->payState();
        $money = fn (string $amount): string => (string) DriverLoadResource::pay($amount, $trip->driver_fee_currency)['text'];

        return [
            'state' => $state->value,
            'text' => __("driver.pay.state.{$state->value}"),
            'fee' => $trip->driver_fee === null ? null : $money($trip->driver_fee),
            'paid' => $state === PayState::Part || bccomp($trip->driver_paid, '0', 2) > 0 ? $money($trip->driver_paid) : null,
            'left' => in_array($state, [PayState::Due, PayState::Part], true) && bccomp($trip->owed(), '0', 2) > 0 ? $money($trip->owed()) : null,
            'payments' => $trip->payments->reject(fn (DriverPayment $payment): bool => $payment->isVoid())->values()->map(fn (DriverPayment $payment): array => [
                'amount' => $money($payment->amount), 'on' => $payment->paid_on->toDateString(), 'method' => $payment->method->getLabel(),
            ])->all(),
        ];
    }
}
