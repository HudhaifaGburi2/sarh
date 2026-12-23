<?php

namespace App\Quotes;

use App\Models\PackingType;
use App\Models\QuoteRequest;
use Illuminate\Database\Eloquent\Builder;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Quotation requests as an Excel file, one row each, headings in the admin's language. */
final class QuoteExport
{
    private const COLUMNS = [
        'reference', 'received', 'status', 'company', 'name', 'country', 'destination', 'phone', 'email',
        'product', 'quantity', 'packing', 'incoterm', 'delivery_window', 'payment', 'notes',
        'assignee', 'language', 'whatsapp_opened', 'campaign', 'source',
    ];

    /** @param Builder<QuoteRequest> $query */
    public static function download(Builder $query): StreamedResponse
    {
        $tz = (string) config('sarh.display_timezone');
        $name = 'quote-requests-'.now($tz)->format('Y-m-d-Hi').'.xlsx';

        return response()->streamDownload(function () use ($query, $tz): void {
            $writer = new Writer;
            $writer->openToFile('php://output');
            $writer->addRow(Row::fromValuesWithStyle(
                array_map(fn (string $column): string => __('quote.admin.fields.'.$column), self::COLUMNS),
                new Style(fontBold: true),
            ));

            // What a visitor typed is text, also when it starts with "=".
            $query->with('assignee')->lazyById(200)->each(function (QuoteRequest $quote) use ($writer, $tz): void {
                $writer->addRow(Row::fromValues(self::row($quote, $tz), detectFormulas: false));
            });

            $writer->close();
        }, $name, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /** @return list<string|float|null> */
    public static function row(QuoteRequest $quote, string $tz): array
    {
        return [
            $quote->reference,
            $quote->created_at?->setTimezone($tz)->format('Y-m-d H:i'),
            $quote->status->getLabel(),
            $quote->company,
            $quote->customer_name,
            $quote->countryName(),
            $quote->destination_port ?? $quote->city,
            $quote->phone_e164,
            $quote->email,
            $quote->productName(),
            (float) $quote->quantity_mt,
            $quote->packing_key ? (PackingType::byKey()->get($quote->packing_key)?->localized('name')->text ?? $quote->packing_key) : null,
            $quote->incoterm?->value,
            $quote->delivery_window,
            $quote->payment_terms?->getLabel(),
            $quote->notes,
            $quote->assignee?->name,
            $quote->locale,
            $quote->whatsapp_opened_at?->setTimezone($tz)->format('Y-m-d H:i'),
            implode(' / ', array_filter([$quote->utm_source, $quote->utm_medium, $quote->utm_campaign])) ?: null,
            $quote->source_url,
        ];
    }
}
