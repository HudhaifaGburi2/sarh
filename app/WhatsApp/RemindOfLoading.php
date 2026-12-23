<?php

namespace App\WhatsApp;

use App\Enums\ShipmentStatus;
use App\Listeners\TellDriverOfLoads;
use App\Models\Load;
use App\Models\Shipment;
use App\Models\WhatsAppConversation;
use App\WhatsApp\Bot\Bot;
use App\WhatsApp\Bot\Cards;
use Illuminate\Support\Carbon;

/** The afternoon before loading: "tomorrow", with the way to cancel while another driver can still be found. */
final class RemindOfLoading
{
    public function __construct(private readonly Bot $bot, private readonly Messenger $messenger) {}

    public function __invoke(): int
    {
        $tomorrow = Carbon::parse(Load::today())->addDay()->toDateString();
        $trips = Shipment::query()->where('status', ShipmentStatus::Assigned)->whereDate('planned_loading_on', $tomorrow)->with(['driver', 'loadingSite'])->get();

        return $trips->filter(function (Shipment $trip): bool {
            $chat = $trip->driver ? WhatsAppConversation::of($trip->driver) : null;

            if (! $chat) {
                return false;
            }

            $this->bot->inItsLanguage($chat, fn () => $this->messenger->tell($chat, Cards::trip($trip)->after(__('bot.trip.tomorrow')),
                Template::TripTomorrow, [TellDriverOfLoads::number($trip), $trip->loadingSite->name], "trip:{$trip->id}:tomorrow", $trip->tracking_no));

            return true;
        })->count();
    }
}
