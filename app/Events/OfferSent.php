<?php

namespace App\Events;

use App\Models\QuoteOffer;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** Staff gave a price for a quotation request. */
class OfferSent
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly QuoteOffer $offer) {}
}
