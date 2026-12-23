<?php

namespace App\Listeners;

use App\Enums\ShipmentStatus;
use App\Events\ShipmentMoved;
use App\Jobs\AnswerWhatsApp;
use App\Merchants\MerchantOrders;
use App\Models\Organization;
use App\Models\User;
use App\Models\WhatsAppConversation;
use App\Partners\Partners;
use App\Settings\BotSettings;
use App\Support\QuietHours;
use App\WhatsApp\Bot\Bot;
use App\WhatsApp\Bot\MerchantCards;
use App\WhatsApp\Messenger;
use App\WhatsApp\Template;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Three pieces of news for each truck of a merchant: it left, it arrived, it is delivered. Only for
 * people who have written to the bot themselves and did not stop the news. Nothing at night.
 */
class TellMerchantOfTrucks implements ShouldQueue
{
    public string $queue = AnswerWhatsApp::QUEUE;

    public function __construct(private readonly Bot $bot, private readonly Messenger $messenger, private readonly BotSettings $settings) {}

    public function withDelay(ShipmentMoved $event): int
    {
        return (int) now()->diffInSeconds(QuietHours::end(), true);
    }

    public function handle(ShipmentMoved $event): void
    {
        // As it stands now: a night may have passed, and one message about it is enough.
        $trip = $event->shipment->refresh();
        $company = $trip->order?->merchant;
        $template = self::newsOf($trip->status);

        if (! config('sarh.features.whatsapp_bot') || ! $this->settings->merchant_news || ! $company || ! $template) {
            return;
        }

        foreach ($company->users as $person) {
            // Their own confirmation on the website is no news to them, nor is the truck to its driver.
            if ($person->id !== $event->event->user_id && $person->id !== $trip->driver?->user_id) {
                $this->tell($person, $company, $trip->tracking_no, $template);
            }
        }
    }

    private function tell(User $person, Organization $company, string $tracking, Template $template): void
    {
        $chat = WhatsAppConversation::query()->where('user_id', $person->id)->whereNull('updates_opt_out_at')->first();
        $trip = $chat && Partners::find($person, $company->id) ? MerchantOrders::truck($company, $tracking) : null;

        if (! $chat || ! $trip) {
            return;
        }

        $this->bot->inItsLanguage($chat, function () use ($chat, $company, $trip, $template): void {
            $this->messenger->tell($chat, MerchantCards::truck($company, $trip)->after(__("bot.buyer.told.{$template->value}")), $template,
                [$trip->tracking_no, $trip->product->localized('name')->text], "buyer:{$chat->id}:{$trip->id}:{$template->value}", $trip->tracking_no);
        });
    }

    /** البوجر may be confirmed after the border, so any stage of the road says that it left. */
    private static function newsOf(ShipmentStatus $status): ?Template
    {
        return match ($status) {
            ShipmentStatus::Loaded, ShipmentStatus::Departed, ShipmentStatus::AtBorder, ShipmentStatus::CustomsCleared, ShipmentStatus::InTransit => Template::TruckLeft,
            ShipmentStatus::Arrived => Template::TruckArrived,
            ShipmentStatus::Delivered => Template::TruckDelivered,
            default => null,
        };
    }
}
