<?php

namespace App\Quotes;

use App\Models\QuoteOffer;
use App\Settings\SalesSettings;
use App\Support\Money;
use Illuminate\Support\Carbon;

/**
 * The message with a price (ADR 0035): the template of Settings › Sales in Arabic and English, and the text in lang/{code}/quote.php
 * for the languages that only buyers in the bot have.
 */
final class OfferMessage
{
    /** Beside those of the request (QuoteMessage::PLACEHOLDERS). Quantity, terms and payment are those of the offer. */
    public const PLACEHOLDERS = ['offer', 'price', 'total', 'place', 'valid_until', 'note'];

    /** WhatsApp takes 4096 in a list, and staff and the bot may add a line. */
    public const MAX_LENGTH = 3900;

    public static function text(QuoteOffer $offer, ?string $template = null): string
    {
        $settings = app(SalesSettings::class);
        $template ??= match ($offer->language) {
            'ar' => $settings->offer_template_ar,
            'en' => $settings->offer_template_en,
            default => (string) __('quote.offer', [], $offer->language),
        };

        // "{incoterm} {place}" with only one of them leaves two spaces.
        return mb_substr((string) preg_replace('/ {2,}/', ' ', QuoteMessage::fill($template, self::values($offer))), 0, self::MAX_LENGTH);
    }

    /** @return array<string, string> */
    private static function values(QuoteOffer $offer): array
    {
        $language = $offer->language;

        return [
            ...QuoteMessage::values($offer->quoteRequest, $language),
            'offer' => $offer->number(),
            'quantity' => Money::number($offer->quantity_mt).' '.__('ui.units.mt', [], $language),
            'price' => Money::text($offer->price_per_ton, $offer->currency),
            'total' => Money::text($offer->total(), $offer->currency),
            'incoterm' => $offer->incoterm->value ?? '',
            'place' => (string) $offer->place,
            'payment' => $offer->payment_terms ? __('quote.payment.'.$offer->payment_terms->value, [], $language) : '',
            'valid_until' => self::day($offer->valid_until, $language),
            'note' => trim((string) $offer->note),
        ];
    }

    public static function day(Carbon $day, string $language): string
    {
        return $day->copy()->locale($language === 'ar' ? 'ar_IQ' : $language)->isoFormat($language === 'zh' ? 'YYYY年M月D日' : 'D MMMM YYYY');
    }
}
