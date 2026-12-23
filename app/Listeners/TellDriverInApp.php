<?php

namespace App\Listeners;

use App\Enums\ClearanceStatus;
use App\Enums\CustomsDirection;
use App\Enums\DriverStatus;
use App\Enums\NewsKind;
use App\Enums\PaperState;
use App\Enums\PlaceStatus;
use App\Enums\RewardStatus;
use App\Enums\ShipmentPaperKind;
use App\Enums\ShipmentStatus;
use App\Events\ClearanceMoved;
use App\Events\DriverPaid;
use App\Events\DriverReviewed;
use App\Events\FeeChanged;
use App\Events\LoadOpened;
use App\Events\PlaceLeft;
use App\Events\PlaceOffered;
use App\Events\PlaceTaken;
use App\Events\PointsEarned;
use App\Events\RewardSettled;
use App\Events\ShipmentMoved;
use App\Events\ShipmentPaperRead;
use App\Jobs\TellDriversOfLoad;
use App\Loads\GroupMessage;
use App\Loyalty\Points;
use App\Loyalty\Program;
use App\Models\Driver;
use App\Models\Load;
use App\Models\LoyaltyEntry;
use App\Models\Shipment;
use App\Notifications\DriverNews;
use App\Shipments\Papers\TripPapers;
use Closure;
use Illuminate\Contracts\Queue\ShouldQueue;

/** What happens to a driver without their own tap goes to their app (App\Notifications\DriverNews). */
class TellDriverInApp implements ShouldQueue
{
    public function __construct(private readonly Program $program) {}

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

    /** Now, and again each time it opens for another level of the loyalty program. */
    public function handleLoadOpened(LoadOpened $event): void
    {
        $load = $event->load;
        TellDriversOfLoad::dispatch($load->id);

        foreach ($load->public_at?->isFuture() ? $this->program->openings($load->public_at) : [] as $moment) {
            TellDriversOfLoad::dispatch($load->id)->delay($moment);
        }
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
            "offer:{$place->id}:{$until->timestamp}", $place->load_id);
    }

    public function handlePlaceTaken(PlaceTaken $event): void
    {
        if ($event->place->source->decidesForDriver() && $event->place->shipment) {
            $this->given($event->place->shipment);
        }
    }

    public function handlePlaceLeft(PlaceLeft $event): void
    {
        $place = $event->place;

        match (true) {
            // Who only waited had no trip that could be cancelled.
            $place->status === PlaceStatus::Expired, $place->status === PlaceStatus::Removed && ! $event->hadTrip => DriverNews::tell($place->driver, NewsKind::OfferExpired, facts: self::road($place->announcement), once: "place:{$place->id}"),
            $place->status === PlaceStatus::Removed => $this->cancelled($place->driver, self::road($place->announcement), $place->reason, "place:{$place->id}"),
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

    /** Their points are theirs from the start; we speak of them once the program is open. */
    public function handlePointsEarned(PointsEarned $event): void
    {
        if (! $this->program->isOpen()) {
            return;
        }

        [$driver, $trip] = [$event->driver, $event->trip];
        $lines = LoyaltyEntry::query()->where('driver_id', $driver->id)->where('shipment_id', $trip->id)->orderBy('id')->get();
        $facts = fn (string $locale): array => [
            'points' => Points::text((int) $lines->sum('points'), $locale), 'total' => Points::text(Points::of($driver), $locale),
            'why' => $lines->map(fn (LoyaltyEntry $line): string => $line->reason->label($locale))->implode($locale === 'ar' ? '، ' : ', '),
        ];
        DriverNews::tell($driver, NewsKind::Points, '#points', $facts, "points:{$trip->id}");

        if ($event->invited) {
            return;
        }

        $now = $this->program->standing($driver);
        if ($now->level->number > $this->program->levelFor(max(0, $now->trips - 1))->number) {
            DriverNews::tell($driver, NewsKind::LevelUp, '#points', fn (string $locale): array => ['level' => $now->level->name($locale), 'gains' => implode($locale === 'ar' ? '، ' : ', ', $now->level->gains($locale))], "level:{$trip->id}");
        }
    }

    public function handleRewardSettled(RewardSettled $event): void
    {
        $request = $event->request;
        $kind = match ($request->status) {
            RewardStatus::Approved => NewsKind::RewardApproved,
            RewardStatus::Given => NewsKind::RewardGiven,
            RewardStatus::Refused => NewsKind::RewardRefused,
            default => null,
        };

        if ($kind) {
            DriverNews::tell($request->driver, $kind, '#points', fn (string $locale): array => [
                'reward' => $request->reward->name($locale), 'reason' => filled($request->note) ? __('news.reason', ['reason' => $request->note], $locale) : '',
            ], "reward:{$request->id}:{$request->status->value}");
        }
    }

    /** The way out of the country is free: the one thing a driver at the border waits for. */
    public function handleClearanceMoved(ClearanceMoved $event): void
    {
        $clearance = $event->clearance;
        $trip = $clearance->shipment;

        if ($clearance->status === ClearanceStatus::Cleared && $clearance->direction === CustomsDirection::Export && $trip->driver && $trip->status->isLive() && ! $trip->status->isAfter(ShipmentStatus::CustomsCleared)) {
            DriverNews::tell($trip->driver, NewsKind::CustomsCleared, '#trip', fn (): array => ['border' => $clearance->border->name], "customs:{$clearance->id}:{$clearance->cleared_at?->timestamp}");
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
    public static function road(Load|Shipment $of): Closure
    {
        return fn (string $locale): array => [
            'product' => (string) $of->product->localized('name', $locale)->text,
            'from' => GroupMessage::place($of->loadingSite, $locale),
            'to' => GroupMessage::place($of->destination, $locale),
        ];
    }
}
