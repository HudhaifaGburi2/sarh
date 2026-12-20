<?php

namespace App\Http\Controllers;

use App\Models\QuoteRequest;
use Illuminate\Http\Response;

/**
 * Beacon from the browser when the visitor reaches WhatsApp with their request. The URL is
 * signed and expires (QuoteForm), so it cannot be called for other requests.
 */
class QuoteOpenedController extends Controller
{
    public function __invoke(QuoteRequest $quote): Response
    {
        if ($quote->whatsapp_opened_at === null) {
            $quote->update(['whatsapp_opened_at' => now()]);
        }

        return response()->noContent();
    }
}
