<?php

namespace App\Shipments;

use App\Enums\ShipmentStatus;
use App\Models\Shipment;
use App\Models\ShipmentLocation;
use App\Support\Origin;
use App\Support\Position;
use Illuminate\Support\Facades\DB;

/** Where the truck is. Only between loading and delivery: nobody is followed before or after a trip. */
final class RecordPosition
{
    /** A phone takes a moment to find itself after the last button. */
    private const AFTER_DELIVERY_MINUTES = 15;

    private const KEEP_DAYS = 90;

    /** @return ShipmentLocation|null null when the trip has not begun or is over: it is not kept */
    public function __invoke(Shipment $shipment, Position $position, Origin $by): ?ShipmentLocation
    {
        return self::isWanted($shipment) ? self::keep($shipment, $position, $by) : null;
    }

    public static function isWanted(Shipment $shipment): bool
    {
        return match (true) {
            $shipment->status === ShipmentStatus::Assigned => false,
            $shipment->status->isLive() => true,
            default => $shipment->status === ShipmentStatus::Delivered && $shipment->delivered_at?->gt(now()->subMinutes(self::AFTER_DELIVERY_MINUTES)),
        };
    }

    public static function keep(Shipment $shipment, Position $position, Origin $by): ShipmentLocation
    {
        return ShipmentLocation::query()->create([
            'shipment_id' => $shipment->id, 'latitude' => $position->latitude, 'longitude' => $position->longitude, 'accuracy_m' => $position->accuracy,
            'source' => $by->source, 'recorded_at' => $by->at,
        ]);
    }

    /** The places of trips that ended long ago, also those written beside a step. Every step itself stays. */
    public static function forget(): int
    {
        $over = fn ($shipments) => $shipments->select('id')->from('shipments')->where(fn ($any) => $any
            ->where('delivered_at', '<', now()->subDays(self::KEEP_DAYS))
            ->orWhere(fn ($cancelled) => $cancelled->where('status', ShipmentStatus::Cancelled)->where('updated_at', '<', now()->subDays(self::KEEP_DAYS))));

        DB::table('shipment_events')->whereNotNull('latitude')->whereIn('shipment_id', $over)->update(['latitude' => null, 'longitude' => null, 'accuracy_m' => null]);

        return DB::table('shipment_locations')->whereIn('shipment_id', $over)->delete();
    }
}
