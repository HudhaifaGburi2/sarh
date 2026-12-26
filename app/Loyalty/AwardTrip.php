<?php

namespace App\Loyalty;

use App\Enums\PointReason;
use App\Enums\ShipmentPaperKind;
use App\Enums\ShipmentStatus;
use App\Events\PointsEarned;
use App\Models\Driver;
use App\Models\LoyaltyEntry;
use App\Models\Shipment;
use App\Settings\LogisticsSettings;
use Illuminate\Support\Facades\DB;

/**
 * The points of a closed trip, for the person who drove it. Asking twice changes nothing. Speed
 * and hours never count: that would push tired drivers.
 */
final class AwardTrip
{
    public function __construct(private readonly Program $program, private readonly LogisticsSettings $logistics) {}

    public function __invoke(Shipment $trip): void
    {
        if ($trip->status !== ShipmentStatus::Closed || $trip->driver_id === null || $trip->order?->bringsTrucks()) {
            return;
        }

        DB::transaction(function () use ($trip): void {
            $driver = Driver::query()->lockForUpdate()->findOrFail($trip->driver_id);

            if (LoyaltyEntry::query()->whereBelongsTo($trip)->exists()) {
                return;
            }

            $trip->loadMissing(['loadingSite', 'destination', 'papers', 'certificate', 'weighSlip', 'events']);
            $reasons = array_filter([
                $trip->crossesBorder() ? PointReason::TripAbroad : PointReason::TripHome,
                $this->isClean($trip) ? PointReason::CleanTrip : null,
                $this->wasOnHoliday($trip) ? PointReason::HolidayTrip : null,
            ]);

            if (array_filter(array_map(fn (PointReason $reason): bool => $this->add($driver, $reason, $trip), $reasons)) !== []) {
                PointsEarned::dispatch($driver, $trip);
            }
            $this->thankInviter($driver, $trip);
        }, attempts: 3);
    }

    /** Seals whole, the receipt photographed, and the weight as it was loaded. */
    private function isClean(Shipment $trip): bool
    {
        return $trip->seals_intact === true && $trip->received_kg !== null
            && $trip->shortagePercent() <= $this->logistics->shortage_percent
            && $trip->paper(ShipmentPaperKind::Receipt) !== null;
    }

    private function wasOnHoliday(Shipment $trip): bool
    {
        $left = $trip->events->first(fn ($event): bool => $event->to_status?->isAfter(ShipmentStatus::AtLoading) ?? false)->occurred_at ?? $trip->assigned_at;

        return $left !== null && $this->program->isHoliday($left, $trip->delivered_at ?? $trip->closed_at ?? now());
    }

    /** Once, for the first trip of the driver they brought. */
    private function thankInviter(Driver $driver, Shipment $trip): void
    {
        if ($driver->invited_by_id === null || LoyaltyEntry::query()->where('invited_driver_id', $driver->id)->exists()) {
            return;
        }

        $inviter = Driver::query()->findOrFail($driver->invited_by_id);

        if ($this->add($inviter, PointReason::Invite, $trip, $driver)) {
            PointsEarned::dispatch($inviter, $trip, $driver);
        }
    }

    private function add(Driver $driver, PointReason $reason, Shipment $trip, ?Driver $invited = null): bool
    {
        $points = $this->program->points($reason);

        if ($points > 0) {
            LoyaltyEntry::query()->create(['driver_id' => $driver->id, 'reason' => $reason, 'points' => $points, 'shipment_id' => $trip->id, 'invited_driver_id' => $invited?->id]);
        }

        return $points > 0;
    }
}
