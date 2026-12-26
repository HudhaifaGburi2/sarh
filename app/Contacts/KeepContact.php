<?php

namespace App\Contacts;

use App\Models\Contact;
use App\Models\QuoteRequest;

/** Keeps who asked for a price: one contact for each number, as they wrote themselves the last time (ADR 0025). */
final class KeepContact
{
    public function __invoke(QuoteRequest $quote, bool $provenByWhatsApp = false): Contact
    {
        $facts = array_filter([
            'name' => $quote->customer_name,
            'company' => $quote->company,
            'country_iso3' => $quote->country_iso3,
            'email' => $quote->email,
            'locale' => $quote->locale,
            'last_request_at' => $quote->created_at,
            // A box left empty the next time takes nothing back: staff do that when asked.
            'wants_offers_at' => $quote->offers_consent_at,
            'whatsapp_confirmed_at' => $provenByWhatsApp ? now() : null,
        ], filled(...));

        $contact = Contact::query()->createOrFirst(['phone_e164' => $quote->phone_e164], $facts);

        if (! $contact->wasRecentlyCreated) {
            // A number typed on the website may be anybody's: it changes nothing that its owner said in WhatsApp.
            $contact->update($contact->whatsapp_confirmed_at && ! $provenByWhatsApp ? ['last_request_at' => $quote->created_at] : $facts);
        }

        return $contact;
    }
}
