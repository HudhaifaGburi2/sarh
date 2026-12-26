<?php

namespace App\Loads;

use App\Enums\LoadAudience;
use App\Enums\PlaceStatus;
use App\Models\Driver;
use App\Models\Load;
use App\Models\LoadPlace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/** What a driver sees: the loads that suit them, and any load by its number. */
final class LoadBoard
{
    public const RELATIONS = ['product', 'loadingSite', 'destination'];

    /** @return Collection<int, Load> theirs first, then open before full, then by loading day */
    public static function for(Driver $driver): Collection
    {
        return self::visible($driver)
            ->where(fn (Builder $any) => $any
                ->whereHas('places', fn (Builder $place) => self::pending($place, $driver))
                ->orWhere(fn (Builder $board) => $board->onBoard()
                    ->where(fn (Builder $its) => $its->whereIn('product_id', $driver->products()->select('products.id'))
                        ->orWhereHas('product.category', fn (Builder $category) => $category->whereIn('family', $driver->carries ?? [])))
                    ->when($driver->vehicle, fn (Builder $its) => $its->where('truck_body', $driver->vehicle->body))
                    ->whereHas('destination', fn (Builder $site) => $site->whereIn('country_iso3', $driver->destinations()))
                    // The one they are driving is under "my trip".
                    ->whereDoesntHave('places', fn (Builder $place) => $place->where('driver_id', $driver->id)->where('status', PlaceStatus::Taken))))
            ->withCount(['places as mine' => fn (Builder $place) => self::pending($place, $driver)])
            ->orderByDesc('mine')->orderByRaw("status = 'filled'")->orderBy('loading_from')->orderByDesc('id')
            ->limit(50)->get();
    }

    /** "أريد النقلة 125": any announced load this driver may know about, also when it no longer suits them. */
    public static function find(Driver $driver, int $number): ?Load
    {
        return self::visible($driver)->find($number);
    }

    /** The driver's own live place on a load. */
    public static function place(Load $load, Driver $driver): ?LoadPlace
    {
        return $load->places()->live()->where('driver_id', $driver->id)->first();
    }

    /** Their live place, or the offer they last let pass, so the app can say so. */
    public static function lastPlace(Load $load, Driver $driver): ?LoadPlace
    {
        $last = $load->places()->where('driver_id', $driver->id)->latest('id')->first();

        return $last?->status->isLive() || $last?->status === PlaceStatus::Expired ? $last : null;
    }

    /** How many are before them. 1 is next. */
    public static function position(LoadPlace $place): int
    {
        return LoadPlace::query()->where('load_id', $place->load_id)->where('status', PlaceStatus::Waiting)->where('id', '<=', $place->id)->count();
    }

    /** @return Builder<Load> */
    private static function visible(Driver $driver): Builder
    {
        return Load::query()->with(self::RELATIONS)->whereNotNull('opened_at')
            ->where(fn (Builder $any) => $any->where('audience', LoadAudience::All)
                ->orWhereHas('chosenDrivers', fn (Builder $chosen) => $chosen->whereKey($driver->id))
                // Our staff can put any driver on it, who can then also give the place up.
                ->orWhereHas('places', fn (Builder $place) => $place->where('driver_id', $driver->id)->whereIn('status', PlaceStatus::live())));
    }

    /** @param Builder<LoadPlace> $place */
    private static function pending(Builder $place, Driver $driver): void
    {
        $place->where('driver_id', $driver->id)->whereIn('status', [PlaceStatus::Waiting, PlaceStatus::Offered]);
    }
}
