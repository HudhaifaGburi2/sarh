<?php

namespace App\WhatsApp;

use App\Models\QuoteRequest;

/**
 * How the site talks to WhatsApp. Today: wa.me links (WaMeChannel). A later phase can
 * bind a WhatsApp Cloud API channel here without changing any page or admin screen.
 */
interface WhatsAppChannel
{
    /** A sales number is set. Without one, links fall back to the contact page. */
    public function isConfigured(): bool;

    /** A request goes on in WhatsApp after it is sent: with the bot or with sales. */
    public function takesQuotes(): bool;

    /** It goes on with the bot, not with a person. */
    public function quotesGoToBot(): bool;

    /** A chat with sales, prefilled with $message. */
    public function chatLink(?string $message = null): string;

    /** The customer's quotation request as a prefilled message, to the bot or to sales; null without a number. */
    public function quoteLink(QuoteRequest $quote): ?string;

    /** Staff's first reply, opened on the customer's number. */
    public function replyLink(QuoteRequest $quote): string;
}
