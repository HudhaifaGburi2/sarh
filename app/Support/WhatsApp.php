<?php

namespace App\Support;

use App\WhatsApp\WhatsAppChannel;

/** Shorthand for views: the bound WhatsAppChannel's sales chat link. */
final class WhatsApp
{
    public static function isConfigured(): bool
    {
        return app(WhatsAppChannel::class)->isConfigured();
    }

    /**
     * Link to a chat with sales, prefilled with $message. While no number is
     * configured it falls back to the contact page, so no button is ever dead.
     */
    public static function link(?string $message = null): string
    {
        return app(WhatsAppChannel::class)->chatLink($message);
    }

    /** Link to a chat with someone else (a driver), prefilled with $message if there is one. */
    public static function to(string $phoneE164, string $message = ''): string
    {
        return 'https://wa.me/'.ltrim($phoneE164, '+').($message === '' ? '' : '?text='.rawurlencode($message));
    }
}
