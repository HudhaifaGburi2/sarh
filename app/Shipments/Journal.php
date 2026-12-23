<?php

namespace App\Shipments;

use App\Enums\ShipmentEventType;
use App\Enums\ShipmentStatus;
use App\Events\ShipmentMoved;
use App\Models\Shipment;
use App\Models\ShipmentEvent;
use App\Support\Origin;
use App\Support\Position;

/** Writes a trip's history. Every change of a shipment's status goes through moved(). */
final class Journal
{
    /** @param array<string, mixed> $data */
    public static function write(Shipment $shipment, ShipmentEventType $type, Origin $by, array $data = [], ?Position $position = null): ShipmentEvent
    {
        if ($position) {
            RecordPosition::keep($shipment, $position, $by);
        }

        return ShipmentEvent::query()->create([
            'shipment_id' => $shipment->id,
            'type' => $type,
            'user_id' => $by->user?->id,
            'source' => $by->source,
            'occurred_at' => $by->at,
            'latitude' => $position?->latitude,
            'longitude' => $position?->longitude,
            'accuracy_m' => $position?->accuracy,
            ...$data,
        ]);
    }

    /** The shipment already has its new status. */
    public static function moved(Shipment $shipment, ShipmentStatus $from, Origin $by, ?string $note = null, ?Position $position = null): void
    {
        $event = self::write($shipment, ShipmentEventType::Status, $by, [
            'from_status' => $from,
            'to_status' => $shipment->status,
            'note' => $note,
            'site_id' => match ($shipment->status) {
                ShipmentStatus::AtLoading, ShipmentStatus::Loaded => $shipment->loading_site_id,
                ShipmentStatus::Arrived, ShipmentStatus::Delivered => $shipment->destination_site_id,
                default => null,
            },
        ], $position);

        ShipmentMoved::dispatch($shipment, $event);
    }
}
