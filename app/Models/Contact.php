<?php

namespace App\Models;

use Database\Factories\ContactFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Someone who asked for a price, one row for each WhatsApp number (ADR 0025).
 *
 * @property Carbon|null $wants_offers_at they ticked "send me offers"; without it they are only written to about their request
 * @property Carbon|null $whatsapp_confirmed_at they wrote from this number, so it is theirs
 * @property Carbon|null $last_request_at
 */
#[Fillable(['phone_e164', 'name', 'company', 'country_iso3', 'email', 'locale', 'wants_offers_at', 'whatsapp_confirmed_at', 'last_request_at', 'note'])]
class Contact extends Model
{
    /** @use HasFactory<ContactFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['wants_offers_at' => 'datetime', 'whatsapp_confirmed_at' => 'datetime', 'last_request_at' => 'datetime'];
    }

    /** @return HasMany<QuoteRequest, $this> */
    public function quoteRequests(): HasMany
    {
        return $this->hasMany(QuoteRequest::class, 'phone_e164', 'phone_e164')->genuine();
    }

    /** What they asked for, each product once. Load quoteRequests.category with it. */
    public function products(): string
    {
        return $this->quoteRequests->map(fn (QuoteRequest $quote): ?string => $quote->category?->localized('name')->text)->filter()->unique()->implode(__('quote.contacts.comma'));
    }
}
