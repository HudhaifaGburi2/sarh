<?php

namespace App\WhatsApp;

use App\Models\QuoteRequest;
use App\Quotes\QuoteMessage;
use App\Settings\BotSettings;
use App\Settings\SalesSettings;
use App\WhatsApp\Cloud\Simulator;

/** WhatsApp through https://wa.me links: no API, the message is prefilled in the app. */
final class WaMeChannel implements WhatsAppChannel
{
    public function __construct(private readonly SalesSettings $settings, private readonly BotSettings $bot) {}

    public function isConfigured(): bool
    {
        return filled($this->settings->whatsapp_number_e164);
    }

    public function takesQuotes(): bool
    {
        return $this->quotesGoToBot() || $this->isConfigured();
    }

    /** Only a bot that really answers: switched on, connected to WhatsApp, and with its number written in the settings. */
    public function quotesGoToBot(): bool
    {
        return $this->settings->quotes_to_bot && config('sarh.features.whatsapp_bot') && ! Simulator::isOn() && filled($this->bot->bot_phone_e164);
    }

    public function chatLink(?string $message = null): string
    {
        if (! $this->isConfigured()) {
            // On the contact page itself a link to it would do nothing: open the request form.
            return route(request()->routeIs('contact') ? 'quote.create' : 'contact');
        }

        return self::link((string) $this->settings->whatsapp_number_e164, $message);
    }

    public function quoteLink(QuoteRequest $quote): ?string
    {
        if ($this->quotesGoToBot()) {
            // Short: the bot finds the rest by the number of the request.
            return self::link((string) $this->bot->bot_phone_e164, QuoteMessage::forBot($quote));
        }

        if (! $this->isConfigured()) {
            return null;
        }

        return self::link((string) $this->settings->whatsapp_number_e164, QuoteMessage::forSales($quote));
    }

    public function replyLink(QuoteRequest $quote): string
    {
        return self::link($quote->phone_e164, QuoteMessage::reply($quote));
    }

    /** wa.me wants the number as digits only, and the text encoded with rawurlencode. */
    public static function link(string $e164, ?string $message = null): string
    {
        $url = 'https://wa.me/'.preg_replace('/\D+/', '', $e164);

        return filled($message) ? $url.'?text='.rawurlencode((string) $message) : $url;
    }
}
