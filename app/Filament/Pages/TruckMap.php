<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Shipments\ShipmentResource;
use App\Loads\GroupMessage;
use App\Models\Shipment;
use App\Shipments\LateTrips;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;

/** Transport › Truck map: where every truck was last seen, the late ones first. It looks again every minute. */
class TruckMap extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMapPin;

    protected static ?string $slug = 'truck-map';

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.pages.truck-map';

    public static function canAccess(): bool
    {
        return auth()->user()?->can('logistics.view') ?? false;
    }

    public static function getNavigationGroup(): string
    {
        return __('logistics.nav_group');
    }

    public static function getNavigationLabel(): string
    {
        return __('shipments.map.title');
    }

    public function getTitle(): string
    {
        return __('shipments.map.title');
    }

    public function getSubheading(): string
    {
        return __('shipments.map.hint');
    }

    public function look(): void
    {
        $this->dispatch('trucks', trucks: $this->trucks()->all());
    }

    /** @return Collection<int, array{id: string, driver: string, plate: string, status: string, to: string, late: string|null, at: array{float, float}|null, seen: string, url: string}> */
    public function trucks(): Collection
    {
        $late = app(LateTrips::class)->query()->pluck('id')->flip();

        return Shipment::query()->live()->with(['driver', 'destination', 'product', 'lastLocation'])->latest('id')->get()
            ->map(fn (Shipment $trip): array => [
                'id' => $trip->tracking_no,
                'driver' => (string) $trip->driver?->full_name,
                'plate' => (string) $trip->plate,
                'status' => $trip->status->label(),
                'to' => GroupMessage::place($trip->destination, app()->getLocale()),
                'late' => $late->has($trip->id) ? LateTrips::reason($trip)->label() : null,
                'at' => $trip->lastLocation ? [(float) $trip->lastLocation->latitude, (float) $trip->lastLocation->longitude] : null,
                'seen' => $trip->lastLocation
                    ? (string) __('shipments.map.seen', ['ago' => $trip->lastLocation->recorded_at->locale(app()->getLocale())->diffForHumans()])
                    : (string) __('shipments.map.never'),
                'url' => ShipmentResource::getUrl('view', ['record' => $trip]),
            ])
            ->sortBy(fn (array $truck): int => $truck['late'] ? 0 : 1)->values();
    }
}
