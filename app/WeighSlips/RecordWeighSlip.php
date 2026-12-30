<?php

namespace App\WeighSlips;

use App\Enums\Refusal;
use App\Enums\ShipmentEventType;
use App\Enums\ShipmentPaperKind;
use App\Enums\ShipmentStatus;
use App\Events\WeighSlipNeedsReview;
use App\Models\Shipment;
use App\Models\ShipmentPaper;
use App\Models\WeighSlip;
use App\Shipments\Journal;
use App\Shipments\Pay\FactoryPrice;
use App\Shipments\Pay\TonPay;
use App\Support\Once;
use App\Support\Origin;
use App\Support\Refused;
use Illuminate\Support\Facades\DB;

/**
 * Writes down a slip of the factory's scale. What was read from the driver's photo waits for a person;
 * only what our staff confirm counts as the loaded weight. They may put it right until the trip is closed.
 */
final class RecordWeighSlip
{
    public function __construct(private readonly SlipChecks $checks) {}

    /** @throws Refused when the weights cannot be right */
    public function confirm(Shipment $shipment, SlipFacts $facts, Origin $by): WeighSlip
    {
        return Once::run($by, 'weigh_slip.confirm', function () use ($shipment, $facts, $by): WeighSlip {
            $shipment = Shipment::query()->lockForUpdate()->findOrFail($shipment->id);

            if (! self::isOpen($shipment)) {
                throw new Refused(Refusal::WrongStep, ['status' => $shipment->status->getLabel()]);
            }

            $slip = WeighSlip::query()->firstOrNew(['shipment_id' => $shipment->id]);
            $before = $slip->isConfirmed() ? $slip->net_kg : null;
            $slip->fill([...self::values($facts), 'confirmed_by' => $by->user?->id, 'confirmed_at' => now()]);

            foreach ($this->checks->problems($shipment, $slip) as $problem) {
                if ($problem->isBlocking()) {
                    throw new Refused(Refusal::SlipBlocked, ['problem' => $problem->label()]);
                }
            }

            $slip->save();
            Journal::write($shipment, ShipmentEventType::WeighSlip, $by, ['note' => implode(' ← ', array_filter([
                __('weighing.journal', ['kg' => number_format((int) $slip->net_kg)], 'ar'),
                $before !== null && $before !== $slip->net_kg ? number_format($before) : null,
            ]))]);
            TonPay::weigh($shipment, (int) $slip->net_kg, $before !== null, $by);
            FactoryPrice::settle($shipment);

            return $slip;
        });
    }

    /** The photo arrived, read or not. It never changes what a person confirmed. */
    public function fromPhoto(ShipmentPaper $paper): void
    {
        DB::transaction(function () use ($paper): void {
            $shipment = Shipment::query()->lockForUpdate()->findOrFail($paper->shipment_id);

            // Photographed again since, or the trip is over.
            if ($shipment->paper(ShipmentPaperKind::WeighSlip)?->id !== $paper->id || ! self::isOpen($shipment)) {
                return;
            }

            $slip = WeighSlip::query()->firstOrNew(['shipment_id' => $shipment->id]);

            if ($slip->isConfirmed()) {
                return;
            }

            $slip->fill(self::values(SlipFacts::fromPhoto($paper)))->save();
            WeighSlipNeedsReview::dispatch($slip);
        });
    }

    /** A factory has a scale. Any other place needs one only when someone is paid by the ton. */
    public static function isExpected(Shipment $shipment): bool
    {
        return $shipment->driver_id !== null && ($shipment->needsCertificate() || $shipment->driver_rate !== null || $shipment->factory_rate !== null);
    }

    public static function isOpen(Shipment $shipment): bool
    {
        return self::isExpected($shipment)
            && ! in_array($shipment->status, [ShipmentStatus::Planned, ShipmentStatus::Cancelled, ShipmentStatus::Closed], true);
    }

    /** @return array<string, string|int|null> */
    private static function values(SlipFacts $facts): array
    {
        return [
            'slip_no' => $facts->number, 'weighed_on' => $facts->weighedOn, 'driver_name' => $facts->driverName, 'plate' => $facts->plate,
            'empty_kg' => $facts->emptyKg, 'total_kg' => $facts->totalKg, 'net_kg' => $facts->netKg,
        ];
    }
}
