<?php

namespace App\Listeners;

use App\Events\OfferSent;
use App\Jobs\AnswerWhatsApp;
use App\Models\QuoteOffer;
use App\Models\WhatsAppConversation;
use App\WhatsApp\Bot\Bot;
use App\WhatsApp\Bot\MerchantCards;
use App\WhatsApp\Messenger;
use App\WhatsApp\Template;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * The price in the client's chat (ADR 0035): the whole offer while the chat is open, otherwise Meta's template, whose button shows
 * it. Only for someone who has written to the bot; to others staff send it themselves.
 */
class TellClientOfOffer implements ShouldQueue
{
    public string $queue = AnswerWhatsApp::QUEUE;

    public function __construct(private readonly Bot $bot, private readonly Messenger $messenger) {}

    public function handle(OfferSent $event): void
    {
        $offer = $event->offer->refresh();
        $quote = $offer->quoteRequest;
        $chat = WhatsAppConversation::withClient($quote->phone_e164);

        // A newer price is already on its way.
        if (! $chat || $quote->latestOffer?->isNot($offer)) {
            return;
        }

        $this->bot->inItsLanguage($chat, fn () => $this->messenger->tell($chat, MerchantCards::request($quote), Template::OfferReady,
            [$quote->reference, $quote->productName() ?: __('account.general_request')], QuoteOffer::once($offer->id), $quote->reference));
    }
}
