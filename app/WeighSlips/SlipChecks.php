<?php

namespace App\WeighSlips;

use App\Certificates\CertificateChecks;
use App\Enums\ShipmentPaperKind;
use App\Enums\SlipProblem;
use App\Models\Shipment;
use App\Models\WeighSlip;
use App\Settings\LogisticsSettings;
use App\Support\PersonName;
use Illuminate\Database\Eloquent\Builder;

/** Holds a slip against the trip, the truck, the بوجر and the other slips, as things stand now. */
final class SlipChecks
{
    public function __construct(private readonly LogisticsSettings $settings) {}

    /** @return list<SlipProblem> */
    public function problems(Shipment $shipment, WeighSlip $slip): array
    {
        $shipment->loadMissing(['loadingSite', 'driver', 'vehicle', 'certificate', 'papers']);
        $facts = $slip->facts();
        $certificate = $shipment->certificate?->isConfirmed() ? $shipment->certificate->net_kg : null;
        $isFar = fn (int $kg): bool => abs($kg - $shipment->planned_kg) > $shipment->planned_kg * $this->settings->weight_far_percent / 100;

        return array_map(SlipProblem::from(...), array_keys(array_filter([
            SlipProblem::NetMissing->value => $facts->netKg === null,
            SlipProblem::SumWrong->value => $facts->sumIsWrong(),
            SlipProblem::SlipUsed->value => $this->isUsed($shipment, $facts),
            SlipProblem::WeightFar->value => $facts->netKg !== null && $isFar($facts->netKg),
            SlipProblem::CertificateDiffers->value => $facts->netKg !== null && $certificate !== null && $certificate !== $facts->netKg,
            SlipProblem::Driver->value => $facts->driverName !== null && $shipment->driver?->full_name && ! PersonName::alike($facts->driverName, $shipment->driver->full_name),
            SlipProblem::Plate->value => $facts->plate !== null && ! CertificateChecks::samePlate($facts->plate, $shipment),
            // Once a person confirmed the values, what the photo left open is answered.
            SlipProblem::PhotoUnclear->value => ! $slip->isConfirmed() && ($shipment->paper(ShipmentPaperKind::WeighSlip)->problems ?? []) !== [],
        ])));
    }

    /** Scales begin again at 1, so a number alone says nothing: the same number with the same weight does. */
    private function isUsed(Shipment $shipment, SlipFacts $facts): bool
    {
        return $facts->number !== null && $facts->netKg !== null && WeighSlip::query()->where('slip_no', $facts->number)->where('net_kg', $facts->netKg)
            ->where('shipment_id', '!=', $shipment->id)->whereHas('shipment', fn (Builder $trip) => $trip->where('loading_site_id', $shipment->loading_site_id))->exists();
    }
}
