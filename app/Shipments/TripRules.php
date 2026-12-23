<?php

namespace App\Shipments;

use App\Enums\Refusal;
use App\Enums\ShipmentStatus;
use App\Models\Shipment;
use App\Support\Origin;
use App\Support\Refused;

/**
 * The trip's state machine. It only goes forward. A driver may skip a step they forgot to
 * report (it then shows as "not reported"), but nobody drives on from loading before the truck
 * is loaded.
 */
final class TripRules
{
    /** What a driver can report. The other steps come from papers or from us. */
    private const BY_DRIVER = [ShipmentStatus::AtLoading, ShipmentStatus::AtBorder, ShipmentStatus::InTransit, ShipmentStatus::Arrived];

    private const AT_BORDER = [ShipmentStatus::AtBorder, ShipmentStatus::CustomsCleared, ShipmentStatus::InTransit];

    /** The one button the driver sees, or null when the next step is not theirs to press. */
    public static function next(Shipment $shipment): ?ShipmentStatus
    {
        return match ($shipment->status) {
            ShipmentStatus::Assigned => ShipmentStatus::AtLoading,
            ShipmentStatus::Loaded, ShipmentStatus::Departed => $shipment->crossesBorder() ? ShipmentStatus::AtBorder : ShipmentStatus::Arrived,
            ShipmentStatus::AtBorder, ShipmentStatus::CustomsCleared => ShipmentStatus::InTransit,
            ShipmentStatus::InTransit => ShipmentStatus::Arrived,
            default => null,
        };
    }

    /** @return list<ShipmentStatus> where staff can move it by hand */
    public static function forStaff(Shipment $shipment): array
    {
        return array_values(array_filter(ShipmentStatus::cases(), fn (ShipmentStatus $to): bool => $to->isAfter($shipment->status) && self::refusal($shipment, $to, true) === null));
    }

    /** @throws Refused */
    public static function assertMay(Shipment $shipment, ShipmentStatus $to, Origin $by): void
    {
        if ($reason = self::refusal($shipment, $to, $by->isStaff())) {
            throw new Refused($reason, ['status' => $shipment->status->getLabel()]);
        }
    }

    /** @return list<ShipmentStatus> the stages of this road, for a timeline */
    public static function stages(Shipment $shipment): array
    {
        return [
            ShipmentStatus::Assigned, ShipmentStatus::AtLoading, ShipmentStatus::Loaded,
            ...$shipment->crossesBorder() ? [ShipmentStatus::AtBorder, ShipmentStatus::InTransit] : [],
            ShipmentStatus::Arrived, ShipmentStatus::Delivered,
        ];
    }

    private static function refusal(Shipment $shipment, ShipmentStatus $to, bool $staff): ?Refusal
    {
        $from = $shipment->status;

        return match (true) {
            // Cancelling has its own action, and a trip begins when a driver is assigned.
            $to === ShipmentStatus::Cancelled, ! $from->isLive() && ! ($from === ShipmentStatus::Delivered && $to === ShipmentStatus::Closed) => Refusal::WrongStep,
            $to === ShipmentStatus::Closed && $from !== ShipmentStatus::Delivered => Refusal::WrongStep,
            ! $staff && ! in_array($to, self::BY_DRIVER, true) => Refusal::WrongStep,
            in_array($to, self::AT_BORDER, true) && ! $shipment->crossesBorder() => Refusal::WrongStep,
            $to->isAfter(ShipmentStatus::Loaded) && $from->isBeforeLoading() => Refusal::WrongStep,
            default => null,
        };
    }
}
