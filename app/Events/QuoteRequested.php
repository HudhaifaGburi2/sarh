<?php

namespace App\Events;

use App\Models\QuoteRequest;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** A visitor sent a quotation request. Listeners email sales and notify staff in the admin. */
class QuoteRequested
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly QuoteRequest $quote) {}
}
