<?php

namespace App\Loads;

use App\Enums\LoadAudience;
use App\Enums\LoadStatus;
use App\Enums\PlaceStatus;
use App\Enums\Refusal;
use App\Events\LoadCancelled;
use App\Events\LoadOpened;
use App\Loyalty\Program;
use App\Models\Load;
use App\Models\LoadPlace;
use App\Models\Order;
use App\Models\Shipment;
use App\Orders\ContractFactory;
use App\Shipments\TripRules;
use App\Support\Origin;
use App\Support\Refused;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** What staff, and the schedule, do with a load: draft › scheduled › open › filled › closed, or cancelled. */
final class RunLoad
{
    public function __construct(private readonly OfferPlaces $offer, private readonly LeaveLoad $leave, private readonly Program $program) {}

    /** Announces it now, or at publish_at when that is still to come. */
    public function publish(Load $load): Load
    {
        return $this->change($load, function (Load $load): void {
            if (! $load->status->isPrivate() || $load->isOver()) {
                throw new Refused(Refusal::Closed);
            }
            self::assertOrderAllows($load);

            if ($load->publish_at?->isFuture()) {
                $load->forceFill(['status' => LoadStatus::Scheduled])->save();

                return;
            }

            $this->open($load);
        });
    }

    /** Staff took the time away from a scheduled load: a draft again, so that nothing waits for a moment that never comes. */
    public function unschedule(Load $load): Load
    {
        return $this->change($load, function (Load $load): void {
            if ($load->status === LoadStatus::Scheduled && $load->publish_at === null) {
                $load->forceFill(['status' => LoadStatus::Draft])->save();
            }
        });
    }

    /** No more places are given. The trips already taken go on. */
    public function close(Load $load): Load
    {
        return $this->change($load, function (Load $load): void {
            if (! $load->status->isRunning()) {
                throw new Refused(Refusal::Closed);
            }

            $this->shut($load);
        });
    }

    /** Opens a closed load again, with a later closing time or last loading day when those have passed. */
    public function reopen(Load $load, ?string $loadingTo = null): Load
    {
        return $this->change($load, function (Load $load) use ($loadingTo): void {
            $load->fill(['closes_at' => $load->closes_at?->isPast() ? null : $load->closes_at, 'loading_to' => $loadingTo ?? $load->loading_to]);

            if ($load->status !== LoadStatus::Closed || $load->isOver()) {
                throw new Refused(Refusal::Closed);
            }
            self::assertOrderAllows($load);

            $this->settle($load);
        });
    }

    /** Calls it off. Trucks not loaded yet are cancelled; loaded ones finish their trip. */
    public function cancel(Load $load, Origin $by, string $reason): Load
    {
        return $this->change($load, function (Load $load) use ($by, $reason): void {
            if ($load->status === LoadStatus::Cancelled) {
                return;
            }

            $wasPrivate = $load->status->isPrivate();
            $places = $load->places()->live()->orderBy('id')->lockForUpdate()->get();
            // The trips are locked before anything is read of them: a driver may be sending the photo of the certificate now.
            Shipment::query()->whereKey($places->pluck('shipment_id')->filter())->orderBy('id')->lockForUpdate()->get();
            $places->load(['shipment.loadingSite', 'shipment.papers', 'shipment.certificate']);

            foreach ($places as $place) {
                if ($place->status !== PlaceStatus::Taken || ! TripRules::isLoaded($place->shipment)) {
                    $this->leave->release($load, $place, PlaceStatus::Removed, $by, $reason);
                }
            }

            $load->forceFill(['status' => LoadStatus::Cancelled])->save();

            if (! $wasPrivate) {
                LoadCancelled::dispatch($load);
            }
        });
    }

    /** More trucks at any time, or fewer, but never below the places given out. */
    public function setTrucks(Load $load, int $needed): Load
    {
        return $this->change($load, function (Load $load) use ($needed): void {
            $given = $load->trucks_needed - $load->freePlaces();

            if ($needed < max(1, $given)) {
                throw new Refused(Refusal::BelowTaken, ['count' => $given]);
            }
            if ($needed > $load->trucks_needed) {
                self::assertOrderAllows($load);
            }

            $load->trucks_needed = $needed;
            $load->status->isRunning() ? $this->settle($load) : $load->save();
        });
    }

    /**
     * The next round of the same deal, as a draft to look over.
     *
     * @param  array<string, mixed>  $changes
     */
    public function nextRound(Load $load, array $changes, Origin $by): Load
    {
        return DB::transaction(function () use ($load, $changes, $by): Load {
            self::assertOrderAllows($load);
            $next = $load->replicate(['status', 'trucks_taken', 'publish_at', 'opened_at', 'public_at', 'closes_at', 'filled_at']);
            $next->fill([...$changes, 'created_by' => $by->user?->id])->save();

            if ($load->audience === LoadAudience::Chosen) {
                $next->chosenDrivers()->sync($load->chosenDrivers()->pluck('drivers.id'));
            }

            return $next;
        });
    }

    /** Every minute: opens and closes on time, passes on places nobody answered for, and offers free ones. */
    public function tick(): void
    {
        $this->each(Load::query()->where('status', LoadStatus::Scheduled)->where('publish_at', '<=', now())->pluck('id'), function (Load $load): void {
            if ($load->status === LoadStatus::Scheduled) {
                $load->isOver() ? $load->forceFill(['status' => LoadStatus::Closed])->save() : $this->open($load);
            }
        });

        $running = Load::query()->whereIn('status', [LoadStatus::Open, LoadStatus::Filled]);
        $this->each((clone $running)->where(fn ($any) => $any->where('closes_at', '<=', now())->orWhere('loading_to', '<', Load::today()))->pluck('id'), function (Load $load): void {
            if ($load->status->isRunning() && $load->isOver()) {
                $this->shut($load);
            }
        });

        // Also a driver who was busy when a place came free and is free now.
        $this->each($running->whereHas('places', fn ($place) => $place->whereIn('status', [PlaceStatus::Waiting, PlaceStatus::Offered]))->pluck('id'), function (Load $load): void {
            $load->places()->where('status', PlaceStatus::Offered)->where('offer_expires_at', '<=', now())->get()
                ->each(fn (LoadPlace $place) => $this->leave->release($load, $place, PlaceStatus::Expired, Origin::system(), null));
            ($this->offer)($load);
        });
    }

    /**
     * One load that fails is reported and does not hold up the others.
     *
     * @param  Collection<int, int>  $ids
     * @param  Closure(Load): void  $do
     */
    private function each(Collection $ids, Closure $do): void
    {
        $ids->each(fn (int $id) => rescue(fn () => $this->change($id, $do)));
    }

    /**
     * No truck is sent for an order that is over, or not agreed yet. The order is locked after the load, as in StartShipment.
     *
     * @throws Refused
     */
    private static function assertOrderAllows(Load $load): void
    {
        $order = $load->order_id ? Order::query()->lockForUpdate()->find($load->order_id) : null;

        if ($order && ! $order->status->isOpen()) {
            throw new Refused(Refusal::OrderClosed, ['status' => $order->status->getLabel()]);
        }

        if ($order) {
            ContractFactory::settle($order, $load->loading_site_id);
        }
    }

    private function open(Load $load): void
    {
        // Chosen drivers were chosen, whatever their level.
        $early = $load->early_access && $load->audience === LoadAudience::All;
        $load->forceFill(['status' => LoadStatus::Open, 'opened_at' => now(), 'public_at' => $early ? $this->program->openToAllAt(now()) : null])->save();
        LoadOpened::dispatch($load);
    }

    private function shut(Load $load): void
    {
        $load->places()->whereIn('status', [PlaceStatus::Waiting, PlaceStatus::Offered])->get()
            ->each(fn (LoadPlace $place) => $this->leave->release($load, $place, PlaceStatus::Expired, Origin::system(), null));
        $load->forceFill(['status' => LoadStatus::Closed])->save();
    }

    /** Open or filled, by the number of trucks; free places go to the drivers waiting. */
    private function settle(Load $load): void
    {
        $isFull = $load->trucks_taken >= $load->trucks_needed;
        $load->forceFill([
            'status' => $isFull ? LoadStatus::Filled : LoadStatus::Open,
            'filled_at' => $isFull ? $load->filled_at ?? now() : null,
        ])->save();
        ($this->offer)($load);
    }

    /** @param Closure(Load): void $do */
    private function change(Load|int $load, Closure $do): Load
    {
        return DB::transaction(function () use ($load, $do): Load {
            $locked = Load::query()->lockForUpdate()->findOrFail($load instanceof Load ? $load->id : $load);
            $do($locked);

            return $locked;
        }, attempts: 3);
    }
}
