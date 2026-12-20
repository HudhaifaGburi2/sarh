<?php

namespace App\Support;

/**
 * wa.me links for the sales number. Step 5 adds the WhatsAppChannel interface and
 * the quote message builder; until then this only builds chat links.
 */
final class WhatsApp
{
    public static function isConfigured(): bool
    {
        return filled(config('sarh.whatsapp_e164'));
    }

    /**
     * Link to a chat with sales, prefilled with $message. While no number is
     * configured it falls back to the contact page, so no button is ever dead.
     */
    public static function link(?string $message = null): string
    {
        if (! self::isConfigured()) {
            return route('contact');
        }

        $number = preg_replace('/\D+/', '', (string) config('sarh.whatsapp_e164'));
        $url = "https://wa.me/{$number}";

        return filled($message) ? $url.'?text='.rawurlencode((string) $message) : $url;
    }
}
