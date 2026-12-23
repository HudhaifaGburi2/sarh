<?php

namespace App\Loads;

use App\Enums\PlaceStatus;
use App\Events\PlaceOffered;
use App\Models\Load;
use App\Models\LoadPlace;
use App\Settings\LogisticsSettings;
use App\Support\Origin;
use Carbon\CarbonImmutable;

/**
 * Asks the first drivers waiting, one for each free place. They are asked, not given it: they
 * may have found other work. A driver who cannot take it now keeps their turn for the next one.
 */
final class OfferPlaces
{
    public function __construct(private readonly LogisticsSettings $settings) {}

    /** Call inside a transaction that has locked the load. */
    public function __invoke(Load $load): void
    {
        $free = $load->status->isRunning() && ! $load->isOver() ? $load->freePlaces() : 0;

        if ($free === 0) {
            return;
        }

        $load->places()->where('status', PlaceStatus::Waiting)->with(['driver.user', 'driver.vehicle', 'driver.organization', 'driver.products'])
            ->orderBy('id')->lockForUpdate()->get()
            ->filter(fn (LoadPlace $place): bool => Eligibility::refusal($place->driver, $load, new Origin($place->driver->user, $place->source)) === null)
            ->take($free)
            ->each(function (LoadPlace $place): void {
                $place->update(['status' => PlaceStatus::Offered, 'offer_expires_at' => $this->until()]);
                PlaceOffered::dispatch($place);
            });
    }

    /** Nobody loses a place because they were asleep: an offer made at night runs from the morning. */
    private function until(): CarbonImmutable
    {
        [$night, $morning] = config('sarh.quiet_hours');
        $local = CarbonImmutable::now((string) config('sarh.display_timezone'));
        $from = match (true) {
            $local->hour >= $night => $local->addDay()->setTime($morning, 0),
            $local->hour < $morning => $local->setTime($morning, 0),
            default => $local,
        };

        return $from->addMinutes($this->settings->offer_minutes)->utc();
    }
}
