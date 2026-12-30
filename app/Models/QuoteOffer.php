<?php

namespace App\Models;

use App\Enums\Incoterm;
use App\Enums\PaymentTerms;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A price sent for a quotation request (ADR 0035), written only by App\Quotes\SendOffer and never changed: a new price is a new
 * offer with the same number and -R1, -R2 after it, as in the company's numbering guide.
 *
 * @property numeric-string $price_per_ton
 * @property numeric-string $quantity_mt
 * @property Incoterm|null $incoterm
 * @property PaymentTerms|null $payment_terms
 * @property Carbon $valid_until
 */
#[Fillable(['quote_request_id', 'revision', 'user_id', 'price_per_ton', 'currency', 'quantity_mt', 'incoterm', 'place', 'payment_terms', 'valid_until', 'note', 'language', 'body'])]
class QuoteOffer extends Model
{
    protected $attributes = ['revision' => 0, 'currency' => 'USD'];

    protected function casts(): array
    {
        return [
            'revision' => 'integer',
            'price_per_ton' => 'decimal:2',
            'quantity_mt' => 'decimal:2',
            'incoterm' => Incoterm::class,
            'payment_terms' => PaymentTerms::class,
            'valid_until' => 'date',
        ];
    }

    /** @return BelongsTo<QuoteRequest, $this> */
    public function quoteRequest(): BelongsTo
    {
        return $this->belongsTo(QuoteRequest::class);
    }

    /** @return BelongsTo<User, $this> */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** SO-20261219-JOR-000005-O, and with -R1 after it once the price was changed. */
    public function number(): string
    {
        return $this->quoteRequest->reference.($this->revision > 0 ? "-R{$this->revision}" : '');
    }

    /** @return numeric-string */
    public function total(): string
    {
        return bcadd(bcmul($this->price_per_ton, $this->quantity_mt, 4), '0.005', 2);
    }

    /** The last day is still a day of the price, in Baghdad. */
    public function isExpired(): bool
    {
        return $this->valid_until->toDateString() < now((string) config('sarh.display_timezone'))->toDateString();
    }

    /** The bot's message about it; null when a person sent the price from their own WhatsApp. */
    public function message(): ?WhatsAppMessage
    {
        return WhatsAppMessage::query()->where('dedupe_key', self::once($this->id))->first();
    }

    /** The same price is told once. */
    public static function once(int $id): string
    {
        return "offer:{$id}";
    }
}
