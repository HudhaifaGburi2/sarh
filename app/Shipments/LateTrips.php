<?php

namespace App\Shipments;

use App\Enums\ShipmentEventType;
use App\Enums\ShipmentStatus;
use App\Enums\TripDelay;
use App\Filament\Resources\Shipments\ShipmentResource;
use App\Filament\Support\StaffTray;
use App\Models\Load;
use App\Models\Shipment;
use App\Settings\LogisticsSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Trucks to ask after. A note from staff counts as news: "called, waits at the border" keeps
 * the trip quiet for another day.
 */
final class LateTrips
{
    public function __construct(private readonly LogisticsSettings $settings) {}

    /** @param Builder<Shipment> $query */
    public function only(Builder $query): void
    {
        $since = $this->since();

        // An event counts from when we heard of it: a phone that was offline tells us of yesterday's step today.
        $query->where(fn (Builder $any) => $any
            ->where(fn (Builder $waiting) => $waiting->where('status', ShipmentStatus::Assigned)
                ->whereRaw('COALESCE((SELECT loading_to FROM loads WHERE loads.id = shipments.load_id), planned_loading_on) < ?', [Load::today()]))
            ->orWhere(fn (Builder $driving) => $driving->whereIn('status', ShipmentStatus::live())->where('status', '!=', ShipmentStatus::Assigned)
                ->whereDoesntHave('events', fn (Builder $event) => $event->whereNotIn('type', [ShipmentEventType::Fee, ShipmentEventType::Customs])->where('created_at', '>', $since))
                ->whereDoesntHave('locations', fn (Builder $place) => $place->where('recorded_at', '>', $since))));
    }

    /** @return Builder<Shipment> */
    public function query(): Builder
    {
        return Shipment::query()->tap($this->only(...));
    }

    /** For a trip that is on the list. */
    public static function reason(Shipment $shipment): TripDelay
    {
        return $shipment->status === ShipmentStatus::Assigned ? TripDelay::NotLoading : TripDelay::Silent;
    }

    /** Rings the office's bell once for each delay. A trip that moved on and stops again rings again. */
    public function tell(): void
    {
        $late = $this->query()->with(['driver', 'destination'])->get();
        Shipment::query()->whereNotNull('late_told_at')->whereKeyNot($late->modelKeys())->toBase()->update(['late_told_at' => null]);

        foreach ($late->whereNull('late_told_at') as $trip) {
            Shipment::query()->whereKey($trip->id)->toBase()->update(['late_told_at' => now()]);
            StaffTray::send(
                __('shipments.notify.late', ['tracking' => $trip->tracking_no], 'ar'),
                implode(' · ', array_filter([self::reason($trip)->label('ar'), $trip->driver?->full_name, $trip->destination->name])),
                'heroicon-o-clock', 'danger', __('shipments.notify.open_trip', [], 'ar'), ShipmentResource::getUrl('view', ['record' => $trip], panel: 'admin'),
            );
        }
    }

    private function since(): Carbon
    {
        return now()->subHours($this->settings->silent_hours);
    }
}
