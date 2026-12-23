<?php

namespace App\Loads;

use App\Enums\LoadStatus;
use App\Enums\PlaceStatus;
use App\Enums\Refusal;
use App\Events\LoadFilled;
use App\Events\PlaceTaken;
use App\Models\Driver;
use App\Models\Load;
use App\Models\LoadPlace;
use App\Shipments\StartShipment;
use App\Support\Once;
use App\Support\Origin;
use App\Support\Refused;

/**
 * A driver takes a place on a load, and gets a shipment with it. The load's row is locked
 * first, so drivers pressing in the same second are served one after the other and the last
 * place goes to one of them. The same lock order (load, then place, then shipment) is used
 * everywhere in App\Loads and App\Shipments.
 */
final class AcceptLoad
{
    public function __construct(private readonly StartShipment $start) {}

    /** @throws Refused */
    public function __invoke(Load $load, Driver $driver, Origin $by): LoadPlace
    {
        return Once::run($by, 'load.accept', function () use ($load, $driver, $by): LoadPlace {
            $load = Load::query()->lockForUpdate()->findOrFail($load->id);
            // Read, not locked: the load's lock guards its places, and a lock on a row that is not there yet
            // would lock the gap where the drivers of other loads are being written (a deadlock).
            $place = $load->places()->live()->where('driver_id', $driver->id)->first();

            if ($place?->isDone()) {
                throw new Refused(Refusal::HadPlace);
            }
            // A second tap: the place is already theirs.
            if ($place?->status === PlaceStatus::Taken) {
                return $place;
            }

            if (! $load->status->isRunning() || $load->isOver()) {
                throw new Refused(Refusal::Closed);
            }
            if ($refused = Eligibility::refusal($driver, $load, $by)) {
                throw $refused;
            }
            if (! $place?->isOfferOpen() && $load->freePlaces() === 0) {
                throw new Refused(Refusal::Full);
            }

            $shipment = $this->start->forLoad($load, $driver, $by);
            $place ??= new LoadPlace(['load_id' => $load->id, 'driver_id' => $driver->id, 'created_by' => $by->user?->id]);
            // Who took it, also when the driver had been waiting for it: the driver hears of it when it was not them.
            $place->fill(['source' => $by->source, 'vehicle_id' => $driver->vehicle_id, 'shipment_id' => $shipment->id, 'status' => PlaceStatus::Taken, 'offer_expires_at' => null])->save();

            $load->trucks_taken++;
            if ($load->trucks_taken === $load->trucks_needed) {
                $load->status = LoadStatus::Filled;
                $load->filled_at = now();
                LoadFilled::dispatch($load);
            }
            $load->save();

            PlaceTaken::dispatch($place);

            return $place;
        });
    }
}
