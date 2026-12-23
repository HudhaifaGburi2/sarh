<?php

namespace App\Shipments;

use App\Enums\ShipmentEventType;
use App\Enums\ShipmentStatus;
use App\Models\Shipment;
use App\Models\ShipmentEvent;
use Illuminate\Support\Carbon;

/** The stages of a trip's road and when each was reached. Drivers and merchants see the same. */
final class TripTimeline
{
    /**
     * @param  Shipment  $trip  with its events, certificate and both sites
     * @return list<array{stage: ShipmentStatus, at: Carbon|null, state: 'done'|'skipped'|'now'|'todo'}> skipped: passed, but nobody reported it
     */
    public static function of(Shipment $trip): array
    {
        $reached = $trip->events->filter(fn (ShipmentEvent $event): bool => $event->to_status !== null && in_array($event->type, [ShipmentEventType::Created, ShipmentEventType::Status], true))
            ->keyBy(fn (ShipmentEvent $event): string => (string) $event->to_status?->value);

        // Confirmed after the truck had driven on.
        if ($trip->certificate?->isConfirmed() && $late = $trip->events->firstWhere('type', ShipmentEventType::Certificate)) {
            $reached->put(ShipmentStatus::Loaded->value, $reached->get(ShipmentStatus::Loaded->value) ?? $late);
        }

        return array_map(function (ShipmentStatus $stage) use ($trip, $reached): array {
            $event = $reached->get($stage->value);

            return [
                'stage' => $stage,
                'at' => $event?->occurred_at,
                'state' => match (true) {
                    $stage === $trip->status => 'now',
                    $event !== null => 'done',
                    $trip->status->isAfter($stage) => 'skipped',
                    default => 'todo',
                },
            ];
        }, TripRules::stages($trip));
    }
}
