<?php

namespace App\Permits;

use App\Enums\Axis;
use App\Enums\Refusal;
use App\Enums\TrucksBy;
use App\Models\Driver;
use App\Models\Load;
use App\Models\Order;
use App\Models\PermitList;
use App\Models\PermitName;
use App\Models\Shipment;
use App\Models\Site;
use App\Support\Refused;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Who may load where. A name may stand in the برقيات of several axes and traders at once; it counts for the axis, the factory
 * and the trader of each, as long as that برقية is current. One truck at a time is the rule of every trip.
 */
final class Permits
{
    /** The factory asks for a permit, the trader brings the trucks, or the driver came with a trader and is not one of ours. */
    public static function needed(Driver $driver, Site $from, ?Order $order): bool
    {
        return $from->needs_permit || $driver->via_trader || $order?->bringsTrucks();
    }

    /** @return Collection<int, PermitList> the current ones with this driver's name */
    public static function of(Driver $driver): Collection
    {
        $hash = $driver->loadMissing('privateDetails')->privateDetails?->national_id_hash;

        return $hash === null ? new Collection : PermitList::query()->current()
            ->whereHas('names', fn ($name) => $name->where('national_id_hash', $hash)->whereNull('refused_at'))->get();
    }

    /** The reason against it, or null. $day: the last day on which the truck may come to load. */
    public static function refusal(Driver $driver, Load|Shipment $what, string $day): ?Refused
    {
        $what->loadMissing(['loadingSite', 'destination', 'order']);

        return ! self::needed($driver, $what->loadingSite, $what->order) || self::covers(self::of($driver), $what, $day)
            ? null : new Refused(Refusal::NoPermit, ['axis' => Axis::to($what->destination)->label(), 'site' => $what->loadingSite->name]);
    }

    /**
     * The loads of a driver's board that no permit stands against: refusal(), asked of the database.
     *
     * @param  Builder<Load>  $loads
     */
    public static function only(Builder $loads, Driver $driver): void
    {
        $permits = self::of($driver);

        $loads->where(function (Builder $any) use ($driver, $permits): void {
            // Without a permit: what needs none. For a trader's driver there is no such load.
            $any->when($driver->via_trader, fn (Builder $none) => $none->whereRaw('1 = 0'), fn (Builder $free) => $free->where(fn (Builder $its) => $its
                ->whereRelation('loadingSite', 'needs_permit', false)->whereDoesntHave('order', fn (Builder $order) => $order->where('trucks_by', TrucksBy::Trader))));

            foreach ($permits as $list) {
                $any->orWhere(fn (Builder $its) => $its->where('loading_site_id', $list->loading_site_id)->where('loading_to', '<=', $list->ends_on)
                    ->whereHas('destination', fn (Builder $site) => $site->onAxis($list->axis))
                    ->when($list->merchant_id, fn (Builder $theirs, int $merchant) => $theirs->whereRelation('order', 'merchant_id', $merchant), fn (Builder $ours) => $ours->whereNull('order_id')));
            }
        });
    }

    /**
     * The drivers worth asking about a load: those who carry its product, or for a trader's own trucks those of their برقيات.
     *
     * @param  Builder<Driver>  $drivers
     */
    public static function candidates(Builder $drivers, Load $load): void
    {
        $load->loadMissing(['order', 'loadingSite', 'destination', 'product.category']);

        $drivers->unless($load->order?->bringsTrucks(), fn (Builder $ours) => $ours->carrying($load->product))
            ->when($load->order?->bringsTrucks() || $load->loadingSite->needs_permit, fn (Builder $listed) => $listed->whereHas('privateDetails', fn (Builder $its) => $its
                ->whereIn('national_id_hash', PermitName::query()->select('national_id_hash')->whereNotNull('national_id_hash')->whereNull('refused_at')
                    ->whereHas('list', fn (Builder $list) => $list->current()->where('loading_site_id', $load->loading_site_id)->where('axis', Axis::to($load->destination))->where('merchant_id', $load->order?->merchant_id)))));
    }

    /** @param Collection<int, PermitList> $permits */
    private static function covers(Collection $permits, Load|Shipment $what, string $day): bool
    {
        $axis = Axis::to($what->destination);

        return $permits->contains(fn (PermitList $list): bool => $list->loading_site_id === $what->loading_site_id && $list->axis === $axis
            && $list->merchant_id === $what->order?->merchant_id && $list->ends_on?->toDateString() >= $day);
    }
}
