<?php

namespace App\Shipments;

use App\Enums\ShipmentStatus;
use App\Models\Load;
use App\Models\Shipment;
use App\Models\ShipmentEvent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The day a truck should reach the customer: what our staff said, or else the usual time of
 * earlier trucks on the same road. Nothing is said rather than guessed: without enough trips,
 * and once the day has passed, there is no day.
 */
final readonly class ExpectedArrival
{
    /** Fewer trips than this say nothing about a road. */
    private const AT_LEAST = 3;

    private const LAST = 20;

    /** @param bool $isUsual worked out, not said by our staff */
    private function __construct(public Carbon $day, public bool $isUsual) {}

    public static function of(Shipment $trip): ?self
    {
        $trip->loadMissing(['events', 'announcement']);

        if ($trip->status === ShipmentStatus::Arrived || ! ($trip->status === ShipmentStatus::Planned || $trip->status->isLive())) {
            return null;
        }

        $day = $trip->expected_on ?? self::usual($trip);

        return $day === null || $day->toDateString() < Load::today() ? null : new self($day, $trip->expected_on === null);
    }

    private static function usual(Shipment $trip): ?Carbon
    {
        $days = self::days($trip->loading_site_id, $trip->destination_site_id);

        if ($days === null) {
            return null;
        }

        $loaded = $trip->events->first(fn (ShipmentEvent $event): bool => in_array($event->to_status, [ShipmentStatus::Loaded, ShipmentStatus::Departed], true));
        // Not loaded yet: from the last day it can load.
        $from = $loaded?->occurred_at->copy()->setTimezone((string) config('sarh.display_timezone'))
            ?? ($trip->announcement->loading_to ?? $trip->planned_loading_on)?->max(Carbon::parse(Load::today()));

        return $from ? Carbon::parse($from->toDateString())->addDays($days) : null;
    }

    /** The middle one of the last trips, in whole days from loading to arrival. */
    private static function days(int $from, int $to): ?int
    {
        $days = Cache::remember("shipments.days.{$from}.{$to}", now()->addHour(), function () use ($from, $to): int {
            $at = fn (ShipmentStatus ...$status) => DB::table('shipment_events')->selectRaw('MIN(occurred_at)')->whereColumn('shipment_id', 'shipments.id')
                ->whereIn('to_status', array_column($status, 'value'));
            $hours = DB::table('shipments')->where('loading_site_id', $from)->where('destination_site_id', $to)
                ->whereIn('status', [ShipmentStatus::Arrived->value, ShipmentStatus::Delivered->value, ShipmentStatus::Closed->value])
                ->select('id')->selectSub($at(ShipmentStatus::Loaded, ShipmentStatus::Departed), 'loaded')->selectSub($at(ShipmentStatus::Arrived), 'arrived')
                ->orderByDesc('id')->limit(self::LAST)->get()
                ->filter(fn (object $trip): bool => $trip->loaded !== null && $trip->arrived > $trip->loaded)
                ->map(fn (object $trip): float => Carbon::parse($trip->loaded)->diffInHours(Carbon::parse($trip->arrived)));

            // Remembered as 0: a missing answer would be asked for again and again.
            return $hours->count() < self::AT_LEAST ? 0 : max(1, (int) ceil((float) $hours->median() / 24));
        });

        return $days ?: null;
    }
}
