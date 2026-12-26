<?php

namespace App\Loads;

use App\Enums\DriverStatus;
use App\Enums\LoadAudience;
use App\Enums\PlaceStatus;
use App\Enums\TrucksBy;
use App\Models\Driver;
use App\Models\Load;
use App\Models\LoadPlace;
use App\Models\Organization;
use App\Models\Shipment;
use App\Support\Origin;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/** What a cargo company sees of the loads and of its own drivers. Another company's drivers never appear. */
final class CompanyBoard
{
    /** @return Collection<int, Load> with the places its drivers have, those first, then by loading day */
    public static function loads(Organization $company): Collection
    {
        $theirs = fn (Builder $place) => $place->whereIn('status', PlaceStatus::live())->whereRelation('driver', 'organization_id', $company->id);

        return Load::query()->with([...LoadBoard::RELATIONS, 'places' => fn ($places) => $places->live()->whereRelation('driver', 'organization_id', $company->id)->with(['driver', 'shipment'])->orderBy('id')])
            ->whereNotNull('opened_at')->onBoard()
            ->where(fn (Builder $any) => $any->where(fn (Builder $all) => $all->where('audience', LoadAudience::All)->whereDoesntHave('order', fn (Builder $order) => $order->where('trucks_by', TrucksBy::Trader)))
                ->orWhereHas('chosenDrivers', fn (Builder $chosen) => $chosen->where('organization_id', $company->id))
                ->orWhereHas('places', $theirs))
            ->withCount(['places as theirs' => $theirs])
            ->orderByDesc('theirs')->orderByRaw("status = 'filled'")->orderBy('loading_from')->orderByDesc('id')
            ->limit(50)->get();
    }

    /** One of those loads. */
    public static function load(Organization $company, int $number): ?Load
    {
        return self::loads($company)->find($number);
    }

    /** @return Collection<int, Driver> everyone who drives for it, also those we have not approved yet */
    public static function drivers(Organization $company): Collection
    {
        return $company->drivers()->with(['vehicle', 'user', 'products', 'organization', 'privateDetails', 'shipments' => fn ($trips) => $trips->live()])
            ->whereIn('status', [DriverStatus::Approved, DriverStatus::Submitted])->orderBy('full_name')->get();
    }

    /**
     * Its approved drivers for this load, with the reason against each or null.
     *
     * @return list<array{driver: Driver, refusal: string|null}> those who can go first
     */
    public static function choices(Organization $company, Load $load, Origin $by): array
    {
        return self::drivers($company)->where('status', DriverStatus::Approved)
            ->reject(fn (Driver $driver): bool => $load->places->contains(fn (LoadPlace $place): bool => $place->driver_id === $driver->id))
            ->map(fn (Driver $driver): array => ['driver' => $driver, 'refusal' => Eligibility::refusal($driver, $load, $by)?->forCompany()])
            ->sortBy(fn (array $choice): bool => $choice['refusal'] !== null)->values()->all();
    }

    /** @return Builder<Shipment> the trips it is or was paid for: those its drivers made while they worked for it */
    public static function trips(Organization $company): Builder
    {
        return Shipment::query()->where('carrier_id', $company->id);
    }
}
