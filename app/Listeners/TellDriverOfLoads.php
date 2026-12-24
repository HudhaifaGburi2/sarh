<?php

namespace App\Listeners;

use App\Enums\DriverStatus;
use App\Enums\PaperState;
use App\Enums\PlaceStatus;
use App\Enums\ShipmentPaperKind;
use App\Enums\ShipmentStatus;
use App\Enums\Source;
use App\Events\DriverPaid;
use App\Events\PlaceLeft;
use App\Events\PlaceOffered;
use App\Events\PlaceTaken;
use App\Events\ShipmentMoved;
use App\Events\ShipmentPaperRead;
use App\Jobs\AnswerWhatsApp;
use App\Models\Driver;
use App\Models\Shipment;
use App\Models\WhatsAppConversation;
use App\Shipments\Papers\TripPapers;
use App\Support\Money;
use App\Support\QuietHours;
use App\WhatsApp\Bot\Bot;
use App\WhatsApp\Bot\Cards;
use App\WhatsApp\Messenger;
use App\WhatsApp\Reply;
use App\WhatsApp\Template;
use Closure;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * News about a load or a trip that the driver did not cause with their own tap. Only the news
 * worth its price has a template; the rest is said when the chat happens to be open.
 */
class TellDriverOfLoads implements ShouldQueue
{
    public string $queue = AnswerWhatsApp::QUEUE;

    public function __construct(private readonly Bot $bot, private readonly Messenger $messenger) {}

    /** An offer made at night can be answered from the morning, so it does not wake anyone. */
    public function withDelay(object $event): int
    {
        return $event instanceof PlaceOffered ? (int) now()->diffInSeconds(QuietHours::end(), true) : 0;
    }

    public function handlePlaceOffered(PlaceOffered $event): void
    {
        $place = $event->place;

        // Answered in the app, or passed on, while this waited.
        if (! $place->isOfferOpen()) {
            return;
        }

        $load = $place->announcement;
        $this->to($place->driver, fn (WhatsAppConversation $chat) => $this->messenger->tell($chat,
            Cards::load($load, $place->driver)->after(__('bot.loads.place_free')),
            Template::PlaceOffered, [(string) $load->id, $load->product->localized('name')->text, Cards::time($place->offer_expires_at)],
            "offer:{$place->id}:{$place->offer_expires_at?->timestamp}", (string) $load->id));
    }

    public function handlePlaceTaken(PlaceTaken $event): void
    {
        $place = $event->place;

        if ($place->source->decidesForDriver() && $place->shipment) {
            $this->given($place->shipment);
        }
    }

    public function handlePlaceLeft(PlaceLeft $event): void
    {
        $place = $event->place;
        $number = (string) $place->load_id;

        if ($place->status === PlaceStatus::Removed && $event->hadTrip) {
            $this->cancelled($place->driver, $number, $place->reason, "place:{$place->id}:removed");

            return;
        }

        // They only waited, or were asked: worth a word while the chat is open, not a paid message.
        $says = match ($place->status) {
            PlaceStatus::Expired => $place->announcement->status->isRunning() ? 'expired' : 'ended',
            PlaceStatus::Removed => $place->announcement->status->isRunning() ? 'removed' : 'called_off',
            default => null,
        };

        if ($says !== null) {
            $this->to($place->driver, fn (WhatsAppConversation $chat) => $this->messenger->tell($chat,
                Reply::text(__("bot.loads.{$says}", ['number' => $number, 'reason' => filled($place->reason) ? $place->reason : __('bot.trip.no_reason')]))
                    ->buttons(['load.list' => __('bot.buttons.loads'), 'human' => __('bot.buttons.human')]), null, [], "place:{$place->id}:{$place->status->value}"));
        }
    }

    public function handleShipmentMoved(ShipmentMoved $event): void
    {
        $trip = $event->shipment;
        $to = $event->event->to_status;

        // Staff may have moved it on again before this ran, and the driver's own step is no news.
        if (! $trip->driver || $trip->status !== $to || $event->event->user_id === $trip->driver->user_id) {
            return;
        }

        $once = "trip:{$trip->id}:{$to->value}";

        match ($to) {
            ShipmentStatus::Assigned => $this->given($trip),
            ShipmentStatus::Loaded => $this->to($trip->driver, fn (WhatsAppConversation $chat) => $this->messenger->tell($chat,
                Cards::trip($trip)->after(__('bot.trip.loaded')),
                // After their photo they have driven on already: it is said only when it costs little.
                $trip->paper(ShipmentPaperKind::Certificate) ? null : Template::TripLoaded, [self::number($trip), $trip->destination->name], $once, $trip->tracking_no)),
            ShipmentStatus::Delivered => $this->to($trip->driver, fn (WhatsAppConversation $chat) => $this->messenger->tell($chat, Cards::delivered($trip), null, [], $once)),
            // With an announcement the driver's place ends too, and says so.
            ShipmentStatus::Cancelled => $trip->load_id === null ? $this->cancelled($trip->driver, self::number($trip), $event->event->note, $once) : null,
            default => null,
        };
    }

    /** Only what the driver has to do again. A good photo needs no more words. */
    public function handleShipmentPaperRead(ShipmentPaperRead $event): void
    {
        $paper = $event->paper;
        $trip = $paper->shipment;

        if ($paper->source !== Source::WhatsApp || TripPapers::certificate($trip) !== PaperState::Again) {
            return;
        }

        $this->to($trip->driver, fn (WhatsAppConversation $chat) => $this->messenger->tell($chat,
            Reply::text(__('bot.trip.certificate.again'))->buttons([
                // They often take the slip of the scale for it.
                ...TripPapers::weighSlip($trip) === PaperState::Wanted ? ["trip.slip:{$trip->tracking_no}" => __('bot.buttons.weigh_slip')] : [],
                "trip.show:{$trip->tracking_no}" => __('bot.buttons.my_trip'), 'human' => __('bot.buttons.human'),
            ]),
            null, [], "paper:{$paper->id}:again"));
    }

    /** Money for a company's truck went to the company, so the driver hears nothing of it. */
    public function handleDriverPaid(DriverPaid $event): void
    {
        $payment = $event->payment;
        $trip = $payment->shipment;

        if ($payment->isVoid() || $trip->carrier_id !== null) {
            return;
        }

        $this->to($trip->driver, function (WhatsAppConversation $chat) use ($payment, $trip): void {
            $money = fn (string $amount): string => __("driver.load.currency.{$payment->currency}", ['amount' => Money::number($amount)]);
            $left = bccomp($trip->owed(), '0', 2) > 0 ? $money($trip->owed()) : __('bot.trip.nothing_left');
            $values = ['amount' => $money($payment->amount), 'number' => self::number($trip), 'left' => $left];
            $this->messenger->tell($chat, Reply::text(__('bot.trip.paid', $values))->buttons(['human' => __('bot.buttons.human')]),
                Template::DriverPaid, array_values($values), "payment:{$payment->id}");
        });
    }

    private function given(Shipment $trip): void
    {
        $this->to($trip->driver, fn (WhatsAppConversation $chat) => $this->messenger->tell($chat,
            Cards::trip($trip)->after(__('bot.trip.given')), Template::TripGiven,
            [self::number($trip), $trip->product->localized('name')->text, $trip->loadingSite->name], "trip:{$trip->id}:given", $trip->tracking_no));
    }

    private function cancelled(Driver $driver, string $number, ?string $reason, string $once): void
    {
        $reason = filled($reason) ? $reason : __('bot.trip.no_reason');
        $this->to($driver, fn (WhatsAppConversation $chat) => $this->messenger->tell($chat,
            Reply::text(__('bot.trip.cancelled', ['number' => $number, 'reason' => $reason]))->buttons(['load.list' => __('bot.buttons.loads'), 'human' => __('bot.buttons.human')]),
            Template::TripCancelled, [$number, $reason], $once));
    }

    /** @param Closure(WhatsAppConversation): void $tell */
    private function to(?Driver $driver, Closure $tell): void
    {
        $chat = $driver?->status === DriverStatus::Approved ? WhatsAppConversation::of($driver) : null;

        if ($chat) {
            $this->bot->inItsLanguage($chat, fn () => $tell($chat));
        }
    }

    /** What the driver calls it: the load's number, or the trip's own when it had no announcement. */
    public static function number(Shipment $trip): string
    {
        return (string) ($trip->load_id ?? $trip->tracking_no);
    }
}
