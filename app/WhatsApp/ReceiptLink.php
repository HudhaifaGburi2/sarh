<?php

namespace App\WhatsApp;

use App\Models\ShipmentPaper;
use Illuminate\Support\Facades\URL;

/**
 * Meta fetches a picture from an address, without signing in. So the receipt's address is signed,
 * works for an hour (the outbox may try again) and is given only to Meta, in a chat of the merchant.
 */
final class ReceiptLink
{
    private const MINUTES = 60;

    public static function to(ShipmentPaper $paper): string
    {
        return url(URL::temporarySignedRoute('whatsapp.receipt', now()->addMinutes(self::MINUTES), ['paper' => $paper->id], false));
    }
}
