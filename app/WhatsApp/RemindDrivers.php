<?php

namespace App\WhatsApp;

use App\Enums\PaperState;
use App\Enums\ShipmentPaperKind;
use App\Enums\ShipmentStatus;
use App\Listeners\TellDriverOfLoads;
use App\Models\Load;
use App\Models\Shipment;
use App\Models\WhatsAppConversation;
use App\Shipments\Papers\TripPapers;
use App\WhatsApp\Bot\Bot;
use App\WhatsApp\Bot\Cards;
use Closure;
use Illuminate\Support\Carbon;

/** Once each afternoon, and once for each thing: loading is tomorrow, or a paper is missing since yesterday. */
final class RemindDrivers
{
    public function __construct(private readonly Bot $bot, private readonly Messenger $messenger) {}

    public function __invoke(): int
    {
        $tomorrow = Carbon::parse(Load::today())->addDay()->toDateString();

        // "Tomorrow" comes with the way to cancel, while another driver can still be found.
        $told = Shipment::query()->where('status', ShipmentStatus::Assigned)->whereDate('planned_loading_on', $tomorrow)->with(['driver', 'loadingSite'])->get()
            ->filter(fn (Shipment $trip): bool => $this->tell($trip, fn (WhatsAppConversation $chat) => $this->messenger->tell($chat, Cards::trip($trip)->after(__('bot.trip.tomorrow')),
                Template::TripTomorrow, [TellDriverOfLoads::number($trip), $trip->loadingSite->name], "trip:{$trip->id}:tomorrow", $trip->tracking_no)));

        $late = Shipment::query()->whereIn('status', [ShipmentStatus::AtLoading, ShipmentStatus::Arrived])
            ->whereDoesntHave('events', fn ($event) => $event->where('occurred_at', '>', now()->subDay()))->with(['driver', 'loadingSite', 'papers', 'certificate'])->get()
            ->filter(function (Shipment $trip): bool {
                $kind = $trip->status === ShipmentStatus::Arrived ? ShipmentPaperKind::Receipt : ShipmentPaperKind::Certificate;
                $state = $kind === ShipmentPaperKind::Receipt ? TripPapers::receipt($trip) : TripPapers::certificate($trip);

                return in_array($state, [PaperState::Wanted, PaperState::Again], true)
                    && $this->tell($trip, fn (WhatsAppConversation $chat) => $this->messenger->tell($chat, Cards::trip($trip)->after(__('bot.trip.reminder')),
                        Template::TripWaiting, [TellDriverOfLoads::number($trip), __("bot.trip.papers.{$kind->value}")], "trip:{$trip->id}:missing:{$kind->value}", $trip->tracking_no));
            });

        return $told->count() + $late->count();
    }

    /** @param Closure(WhatsAppConversation): void $tell */
    private function tell(Shipment $trip, Closure $tell): bool
    {
        $chat = $trip->driver ? WhatsAppConversation::of($trip->driver) : null;

        if (! $chat) {
            return false;
        }

        $this->bot->inItsLanguage($chat, fn () => $tell($chat));

        return true;
    }
}
