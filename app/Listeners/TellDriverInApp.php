<?php

namespace App\Listeners;

use App\Enums\DriverStatus;
use App\Enums\NewsKind;
use App\Enums\PaperState;
use App\Enums\PlaceStatus;
use App\Enums\ShipmentPaperKind;
use App\Enums\ShipmentStatus;
use App\Enums\Source;
use App\Events\DriverPaid;
use App\Events\DriverReviewed;
use App\Events\FeeChanged;
use App\Events\LoadOpened;
use App\Events\PlaceLeft;
use App\Events\PlaceOffered;
use App\Events\PlaceTaken;
use App\Events\ShipmentMoved;
use App\Events\ShipmentPaperRead;
use App\Loads\GroupMessage;
use App\Loads\LoadDrivers;
use App\Models\Driver;
use App\Models\Load;
use App\Models\Shipment;
use App\Notifications\DriverNews;
use App\Shipments\Papers\TripPapers;
use Closure;
use Illuminate\Contracts\Queue\ShouldQueue;

/** What happens to a driver without their own tap goes to their app (App\Notifications\DriverNews). */
class TellDriverInApp implements ShouldQueue
{
    public function handleReviewed(DriverReviewed $event): void
    {
        $driver = $event->driver;
        $once = (string) $driver->reviewed_at?->timestamp;

        match ($driver->status) {
            DriverStatus::Approved => DriverNews::tell($driver, NewsKind::Approved, once: $once),
            DriverStatus::Rejected => DriverNews::tell($driver, NewsKind::SentBack, facts: fn (): array => ['reason' => (string) $driver->rejection_reason], once: $once),
            default => null,
        };
    }

    public function handleLoadOpened(LoadOpened $event): void
    {
        $load = $event->load;

        if (! $load->status->isRunning() || $load->isOver()) {
            return;
        }

        LoadDrivers::of($load)->each(fn (Driver $driver) => DriverNews::tell($driver, NewsKind::NewLoad, "#load-{$load->id}", self::road($load), "load:{$load->id}", $load->id));
    }

    public function handlePlaceOffered(PlaceOffered $event): void
    {
        $place = $event->place;

        if (! $place->isOfferOpen()) {
            return;
        }

        $until = $place->offer_expires_at->setTimezone((string) config('sarh.display_timezone'));
        DriverNews::tell($place->driver, NewsKind::PlaceOffered, "#load-{$place->load_id}",
            fn (string $locale): array => [...self::road($place->announcement)($locale), 'time' => $until->locale($locale === 'ar' ? 'ar_IQ' : 'en')->translatedFormat('g:i A')],
            "offer:{$place->id}:{$until->timestamp}");
    }

    public function handlePlaceTaken(PlaceTaken $event): void
    {
        if ($event->place->source === Source::Admin && $event->place->shipment) {
            $this->given($event->place->shipment);
        }
    }

    public function handlePlaceLeft(PlaceLeft $event): void
    {
        $place = $event->place;

        match ($place->status) {
            PlaceStatus::Expired => DriverNews::tell($place->driver, NewsKind::OfferExpired, facts: self::road($place->announcement), once: "place:{$place->id}"),
            PlaceStatus::Removed => $this->cancelled($place->driver, self::road($place->announcement), $place->reason, "place:{$place->id}"),
            default => null,
        };
    }

    public function handleShipmentMoved(ShipmentMoved $event): void
    {
        $trip = $event->shipment;
        $to = $event->event->to_status;

        // With an announcement the driver's place says so.
        if (! $trip->driver || $trip->load_id !== null || $trip->status !== $to) {
            return;
        }

        match ($to) {
            ShipmentStatus::Assigned => $this->given($trip),
            ShipmentStatus::Cancelled => $this->cancelled($trip->driver, self::road($trip), $event->event->note, "trip:{$trip->id}"),
            default => null,
        };
    }

    public function handlePaperRead(ShipmentPaperRead $event): void
    {
        $paper = $event->paper;
        $trip = $paper->shipment()->with('driver')->firstOrFail();

        if ($paper->kind === ShipmentPaperKind::Certificate && $trip->driver && TripPapers::certificate($trip) === PaperState::Again) {
            DriverNews::tell($trip->driver, NewsKind::CertificateAgain, '#trip', once: "paper:{$paper->id}");
        }
    }

    public function handleDriverPaid(DriverPaid $event): void
    {
        $trip = $event->payment->shipment;

        // A cargo company's money goes to the company.
        if ($trip->driver && $trip->carrier_id === null) {
            DriverNews::tell($trip->driver, NewsKind::Paid, '#pay', self::road($trip), "payment:{$event->payment->id}");
        }
    }

    public function handleFeeChanged(FeeChanged $event): void
    {
        $trip = $event->shipment;

        if ($trip->driver && $trip->carrier_id === null) {
            DriverNews::tell($trip->driver, NewsKind::FeeChanged, $trip->status->isLive() ? '#trip' : '#pay', self::road($trip));
        }
    }

    private function given(Shipment $trip): void
    {
        DriverNews::tell($trip->driver, NewsKind::TripGiven, '#trip', self::road($trip), "trip:{$trip->id}:{$trip->driver_id}");
    }

    /** @param Closure(string): array<string, string> $road */
    private function cancelled(Driver $driver, Closure $road, ?string $reason, string $once): void
    {
        DriverNews::tell($driver, NewsKind::TripCancelled, '',
            fn (string $locale): array => [...$road($locale), 'reason' => filled($reason) ? __('news.reason', ['reason' => $reason], $locale) : ''], $once);
    }

    /**
     * Its product and the towns, never the sites' or the customer's names: a phone shows this
     * to whoever holds it.
     *
     * @return Closure(string): array<string, string>
     */
    private static function road(Load|Shipment $of): Closure
    {
        return fn (string $locale): array => [
            'product' => (string) $of->product->localized('name', $locale)->text,
            'from' => GroupMessage::place($of->loadingSite, $locale),
            'to' => GroupMessage::place($of->destination, $locale),
        ];
    }
}
