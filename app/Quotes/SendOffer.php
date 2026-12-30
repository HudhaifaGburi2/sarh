<?php

namespace App\Quotes;

use App\Enums\OrderStatus;
use App\Enums\QuoteStatus;
use App\Enums\Refusal;
use App\Events\OfferSent;
use App\Models\QuoteOffer;
use App\Models\QuoteRequest;
use App\Models\User;
use App\Support\Refused;
use Illuminate\Support\Facades\DB;

/** Gives a price for a quotation request (ADR 0035). The only place that writes one; who tells the client listens to OfferSent. */
final class SendOffer
{
    /**
     * @param  array<string, mixed>  $terms  price_per_ton, currency, quantity_mt, incoterm, place, payment_terms, valid_until, note
     * @param  string  $language  the one the client reads
     *
     * @throws Refused when it is an order already: its price was agreed
     */
    public function __invoke(QuoteRequest $quote, array $terms, string $language, User $staff): QuoteOffer
    {
        $offer = DB::transaction(function () use ($quote, $terms, $language, $staff): QuoteOffer {
            // Two people who answer at once give two numbers, not one twice.
            $quote = QuoteRequest::query()->lockForUpdate()->findOrFail($quote->id);

            if ($order = $quote->orders()->where('status', '!=', OrderStatus::Cancelled)->first()) {
                throw new Refused(Refusal::HasOrder, ['order' => $order->reference]);
            }

            $offer = self::draft($quote, $terms, $language)->fill(['user_id' => $staff->id]);
            $offer->body = OfferMessage::text($offer);
            $offer->save();
            $quote->update(['status' => QuoteStatus::OfferSent]);

            return $offer;
        });

        $quote->refresh();
        OfferSent::dispatch($offer);

        return $offer;
    }

    /**
     * The offer as it would be, not saved: for the preview.
     *
     * @param  array<string, mixed>  $terms
     */
    public static function draft(QuoteRequest $quote, array $terms, string $language): QuoteOffer
    {
        $last = $quote->offers()->max('revision');

        return (new QuoteOffer([...$terms, 'quote_request_id' => $quote->id, 'revision' => $last === null ? 0 : $last + 1, 'language' => $language]))->setRelation('quoteRequest', $quote);
    }
}
