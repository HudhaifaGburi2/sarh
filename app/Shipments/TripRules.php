<?php

namespace App\Shipments;

use App\Enums\PaperState;
use App\Enums\Refusal;
use App\Enums\ShipmentStatus;
use App\Enums\Source;
use App\Models\Shipment;
use App\Shipments\Papers\TripPapers;
use App\Support\Origin;
use App\Support\Refused;

/**
 * The trip's state machine. It only goes forward. A driver may skip a step they forgot to
 * report (it then shows as "not reported"), but nobody drives on from a manufacturer before
 * the certificate (بوجر) is at least photographed, and only a confirmed one means "loaded".
 * A trip is closed once what arrived is confirmed (App\Shipments\ConfirmDelivery).
 */
final class TripRules
{
    /** What a driver can report. The other steps come from papers or from us. */
    private const BY_DRIVER = [ShipmentStatus::AtLoading, ShipmentStatus::AtBorder, ShipmentStatus::InTransit, ShipmentStatus::Arrived, ShipmentStatus::Delivered];

    private const AT_BORDER = [ShipmentStatus::AtBorder, ShipmentStatus::CustomsCleared, ShipmentStatus::InTransit];

    /** The one button the driver sees, or null when the next step is not theirs to press. */
    public static function next(Shipment $shipment): ?ShipmentStatus
    {
        $onTheRoad = $shipment->crossesBorder() ? ShipmentStatus::AtBorder : ShipmentStatus::Arrived;

        return match ($shipment->status) {
            ShipmentStatus::Assigned => ShipmentStatus::AtLoading,
            // A port or a store gives no certificate: the driver says it is loaded.
            ShipmentStatus::AtLoading => $shipment->needsCertificate() ? (self::isLoaded($shipment) ? $onTheRoad : null) : ShipmentStatus::Loaded,
            ShipmentStatus::Loaded, ShipmentStatus::Departed => $onTheRoad,
            ShipmentStatus::AtBorder, ShipmentStatus::CustomsCleared => ShipmentStatus::InTransit,
            ShipmentStatus::InTransit => ShipmentStatus::Arrived,
            default => null,
        };
    }

    /** @return list<ShipmentStatus> every button of this road, from the first to the last */
    public static function buttons(Shipment $shipment): array
    {
        return [
            ShipmentStatus::AtLoading,
            ...$shipment->needsCertificate() ? [] : [ShipmentStatus::Loaded],
            ...$shipment->crossesBorder() ? [ShipmentStatus::AtBorder, ShipmentStatus::InTransit] : [],
            ShipmentStatus::Arrived,
        ];
    }

    /** By its status, or because the certificate was photographed and only waits to be confirmed. */
    public static function isLoaded(Shipment $shipment): bool
    {
        return ! $shipment->status->isBeforeLoading()
            || in_array(TripPapers::certificate($shipment), [PaperState::Reading, PaperState::Sent, PaperState::Confirmed, PaperState::Optional], true);
    }

    /** They said they arrived, or that is their next button and they forgot it. */
    public static function isAtCustomer(Shipment $shipment): bool
    {
        return $shipment->status === ShipmentStatus::Arrived || self::next($shipment) === ShipmentStatus::Arrived;
    }

    /** @return list<ShipmentStatus> where staff can move it by hand */
    public static function forStaff(Shipment $shipment): array
    {
        return array_values(array_filter(ShipmentStatus::cases(), fn (ShipmentStatus $to): bool => $to->isAfter($shipment->status) && self::refusal($shipment, $to, true) === null));
    }

    /** @throws Refused */
    public static function assertMay(Shipment $shipment, ShipmentStatus $to, Origin $by): void
    {
        // The system moves a trip only for something our staff or a company did, such as clearing customs.
        if ($reason = self::refusal($shipment, $to, $by->isStaff() || $by->source === Source::System)) {
            throw new Refused($reason, ['status' => $shipment->status->getLabel()]);
        }
    }

    /** @return list<ShipmentStatus> the stages of this road, for a timeline */
    public static function stages(Shipment $shipment): array
    {
        return [
            ShipmentStatus::Assigned, ShipmentStatus::AtLoading, ShipmentStatus::Loaded,
            ...$shipment->crossesBorder() ? [ShipmentStatus::AtBorder, ...$shipment->border_site_id ? [ShipmentStatus::CustomsCleared] : [], ShipmentStatus::InTransit] : [],
            ShipmentStatus::Arrived, ShipmentStatus::Delivered,
        ];
    }

    private static function refusal(Shipment $shipment, ShipmentStatus $to, bool $staff): ?Refusal
    {
        $from = $shipment->status;
        $needsPaper = $shipment->needsCertificate();
        $certificate = $needsPaper && $shipment->certificate?->isConfirmed() ? $shipment->certificate : null;

        return match (true) {
            // Cancelling has its own action, and a trip begins when a driver is assigned.
            $to === ShipmentStatus::Cancelled, ! $from->isLive() && ! ($from === ShipmentStatus::Delivered && $to === ShipmentStatus::Closed) => Refusal::WrongStep,
            $to === ShipmentStatus::Closed && $from !== ShipmentStatus::Delivered => Refusal::WrongStep,
            in_array($to, [ShipmentStatus::Loaded, ShipmentStatus::Closed], true) && $needsPaper && ! $certificate => Refusal::NeedsCertificate,
            ! $staff && ! in_array($to, self::BY_DRIVER, true) && $to !== ShipmentStatus::Loaded && ! ($to === ShipmentStatus::Departed && $certificate?->left_at) => Refusal::WrongStep,
            ! $staff && $to === ShipmentStatus::Delivered && ! self::isAtCustomer($shipment) => Refusal::WrongStep,
            $to === ShipmentStatus::Closed && ! $shipment->delivery_confirmed_at => Refusal::NeedsDelivery,
            // By the ton, the pay is not known before the weight, and a closed trip takes no slip.
            $to === ShipmentStatus::Closed && $shipment->driver_id !== null && $shipment->isFeeEstimated() => Refusal::NeedsWeight,
            in_array($to, self::AT_BORDER, true) && ! $shipment->crossesBorder() => Refusal::WrongStep,
            $to->isAfter(ShipmentStatus::Loaded) && ! self::isLoaded($shipment) => $needsPaper ? Refusal::NeedsCertificate : Refusal::WrongStep,
            default => null,
        };
    }
}
