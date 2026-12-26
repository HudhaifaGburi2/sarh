<?php

namespace App\Quotes;

use App\Contacts\KeepContact;
use App\Models\QuoteRequest;

/** Someone wrote the number of a website request in WhatsApp: the same phone proves that the request is theirs. */
final class ConfirmOnWhatsApp
{
    public function __construct(private readonly KeepContact $contact) {}

    /** The request, or null when it is not of this phone. Staff see that someone else wrote about it. */
    public function __invoke(string $reference, string $phoneE164): ?QuoteRequest
    {
        $quote = QuoteRequest::query()->genuine()->where('reference', $reference)->first();

        if (! $quote || $phoneE164 === '') {
            return null;
        }

        if ($quote->phone_e164 !== $phoneE164) {
            // Often the client, with a slip in the number they typed.
            $note = __('quote.admin.other_phone', ['phone' => "\u{2066}{$phoneE164}\u{2069}"], 'ar');

            if ($quote->notes()->where('body', $note)->doesntExist()) {
                $quote->notes()->create(['body' => $note]);
            }

            return null;
        }

        $quote->update(['whatsapp_opened_at' => $quote->whatsapp_opened_at ?? now()]);
        ($this->contact)($quote, provenByWhatsApp: true);

        return $quote;
    }
}
