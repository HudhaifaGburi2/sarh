<?php

namespace App\Loads;

use App\Enums\PlaceStatus;
use App\Enums\Refusal;
use App\Models\Driver;
use App\Models\Load;
use App\Models\LoadPlace;
use App\Support\Once;
use App\Support\Origin;
use App\Support\Refused;

/**
 * The load is full: the driver waits, in the order they asked. If a place came free in the
 * meantime they are offered it at once (status "offered" instead of "waiting").
 */
final class JoinWaitingList
{
    public function __construct(private readonly OfferPlaces $offer, private readonly LeaveLoad $leave) {}

    /** @throws Refused */
    public function __invoke(Load $load, Driver $driver, Origin $by): LoadPlace
    {
        return Once::run($by, 'load.wait', function () use ($load, $driver, $by): LoadPlace {
            $load = Load::query()->lockForUpdate()->findOrFail($load->id);
            // Not locked, as in AcceptLoad: the load's lock guards its places.
            $place = $load->places()->live()->where('driver_id', $driver->id)->first();

            $tooLate = $place?->status === PlaceStatus::Offered && ! $place->isOfferOpen();

            if ($place?->isDone()) {
                throw new Refused(Refusal::HadPlace);
            }
            if ($place && ! $tooLate) {
                return $place;
            }
            if (! $load->status->isRunning() || $load->isOver()) {
                throw new Refused(Refusal::Closed);
            }
            if ($refused = Eligibility::refusal($driver, $load, $by)) {
                throw $refused;
            }

            // They let an offer pass: they may wait again, behind the others.
            if ($place) {
                $this->leave->release($load, $place, PlaceStatus::Expired, $by, null);
            }

            $place = LoadPlace::query()->create([
                'load_id' => $load->id, 'driver_id' => $driver->id, 'vehicle_id' => $driver->vehicle_id,
                'status' => PlaceStatus::Waiting, 'source' => $by->source, 'created_by' => $by->user?->id,
            ]);
            ($this->offer)($load);

            return $place->refresh();
        });
    }
}
