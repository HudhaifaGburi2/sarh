<?php

namespace App\Contacts;

use App\Models\Contact;
use App\Support\Countries;
use Illuminate\Database\Eloquent\Builder;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The contacts as an Excel file, headings in the admin's language. */
final class ContactExport
{
    private const COLUMNS = ['name', 'company', 'phone', 'country', 'email', 'products', 'requests', 'language', 'wants_offers', 'confirmed', 'last_request', 'added', 'note'];

    /** @param Builder<Contact> $query */
    public static function download(Builder $query): StreamedResponse
    {
        $tz = (string) config('sarh.display_timezone');

        return response()->streamDownload(function () use ($query, $tz): void {
            $writer = new Writer;
            $writer->openToFile('php://output');
            $writer->addRow(Row::fromValuesWithStyle(
                array_map(fn (string $column): string => __('quote.contacts.fields.'.$column), self::COLUMNS),
                new Style(fontBold: true),
            ));

            // What a visitor typed is text, also when it starts with "=".
            $query->with('quoteRequests.category')->lazyById(200)->each(function (Contact $contact) use ($writer, $tz): void {
                $writer->addRow(Row::fromValues(self::row($contact, $tz), detectFormulas: false));
            });

            $writer->close();
        }, 'contacts-'.now($tz)->format('Y-m-d-Hi').'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /** @return list<string|int|null> */
    public static function row(Contact $contact, string $tz): array
    {
        $day = fn (mixed $at): ?string => $at?->setTimezone($tz)->format('Y-m-d');

        return [
            $contact->name, $contact->company, $contact->phone_e164, Countries::name($contact->country_iso3), $contact->email, $contact->products(),
            $contact->quoteRequests->count(), $contact->locale, $day($contact->wants_offers_at), $day($contact->whatsapp_confirmed_at),
            $day($contact->last_request_at), $day($contact->created_at), $contact->note,
        ];
    }
}
