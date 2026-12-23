<?php

namespace App\Loads;

use App\Enums\LoadStatus;
use App\Enums\PlaceStatus;
use App\Enums\Refusal;
use App\Enums\Source;
use App\Events\PlaceLeft;
use App\Models\Load;
use App\Models\LoadPlace;
use App\Models\Shipment;
use App\Settings\LogisticsSettings;
use App\Shipments\CancelShipment;
use App\Shipments\TripRules;
use App\Support\Once;
use App\Support\Origin;
use App\Support\Refused;

/**
 * A place on a load, or the wait for one, ends: the driver gives it up, or staff or the driver's
 * company take it back. Its shipment is cancelled, and the place goes to the next driver waiting.
 */
final class LeaveLoad
{
    public function __construct(private readonly OfferPlaces $offer, private readonly LogisticsSettings $settings) {}

    /** @throws Refused once the truck is loaded: then only staff can cancel */
    public function __invoke(LoadPlace $place, Origin $by, ?string $reason = null): LoadPlace
    {
        // Taken back by us or by their company, and the driver is told; or given up by the driver.
        $as = $by->source->decidesForDriver() ? PlaceStatus::Removed : PlaceStatus::Left;

        return $this->end($place, $as, $by, $reason);
    }

    public function noShow(LoadPlace $place, Origin $by): LoadPlace
    {
        return $this->end($place, PlaceStatus::NoShow, $by, null);
    }

    /** Staff heard a good reason: it no longer counts against the driver. */
    public function excuse(LoadPlace $place, Origin $by): LoadPlace
    {
        $place->update(['is_late' => false]);
        activity('loads')->performedOn($place)->causedBy($by->user)->event('excused')->log('excused');

        return $place;
    }

    private function end(LoadPlace $place, PlaceStatus $as, Origin $by, ?string $reason): LoadPlace
    {
        return Once::run($by, 'load.leave', function () use ($place, $as, $by, $reason): LoadPlace {
            $load = Load::query()->lockForUpdate()->findOrFail($place->load_id);
            $place = LoadPlace::query()->lockForUpdate()->findOrFail($place->id);

            if (! $place->status->isLive()) {
                return $place;
            }

            $this->release($load, $place, $as, $by, $reason);
            ($this->offer)($load);

            return $place;
        });
    }

    /** Ends one place of a locked load, without asking the next driver. */
    public function release(Load $load, LoadPlace $place, PlaceStatus $as, Origin $by, ?string $reason): void
    {
        $hadTrip = $place->status === PlaceStatus::Taken;

        if ($hadTrip) {
            $shipment = Shipment::query()->lockForUpdate()->findOrFail($place->shipment_id);

            if (! $by->isStaff() && TripRules::isLoaded($shipment)) {
                throw new Refused(Refusal::TooLate);
            }

            CancelShipment::apply($shipment, $by, $reason);
            $load->trucks_taken--;

            if ($load->status === LoadStatus::Filled) {
                $load->status = LoadStatus::Open;
                $load->filled_at = null;
            }
            $load->save();
        }

        $place->update([
            'status' => $as, 'reason' => $reason, 'offer_expires_at' => null, 'ended_at' => now(),
            'is_late' => $hadTrip && ($as === PlaceStatus::NoShow || (($as === PlaceStatus::Left || $by->source === Source::Company) && $this->isLate($load))),
        ]);

        PlaceLeft::dispatch($place, $hadTrip, $by);
    }

    /** Giving up a place now would count as a late cancellation. */
    public function isLate(Load $load): bool
    {
        $loading = $load->loading_from->copy()->shiftTimezone((string) config('sarh.display_timezone'));

        return now()->addHours($this->settings->late_cancel_hours)->isAfter($loading);
    }
}
