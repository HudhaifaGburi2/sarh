<?php

namespace App\Models;

use App\Enums\Incoterm;
use App\Enums\PaymentTerms;
use App\Enums\QuoteStatus;
use App\Models\Concerns\KeptWhileUsed;
use App\Support\Countries;
use Database\Factories\QuoteRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A quotation request from the public site, with a snapshot of the grade as the customer
 * saw it. Reference: SO-YYYYMMDD-CCC-NNNNNN-O, the number of its offer; older ones and spam have
 * QR-YYYYMMDD-NNNN (App\Support\References).
 *
 * @property QuoteStatus $status
 * @property Incoterm|null $incoterm
 * @property PaymentTerms|null $payment_terms
 * @property Carbon|null $whatsapp_opened_at
 * @property Carbon $consent_at
 * @property array{name?: string, grade_code?: string|null, standard?: string|null, category?: string|null, key_specs?: list<string>, photo_url?: string|null, url?: string|null}|null $product_snapshot
 */
#[Fillable([
    'reference', 'locale', 'product_id', 'category_id', 'product_snapshot', 'media_id',
    'customer_name', 'company', 'country_iso3', 'city', 'destination_port', 'phone_e164', 'email',
    'quantity_mt', 'packing_key', 'incoterm', 'delivery_window', 'payment_terms', 'notes', 'consent_at', 'offers_consent_at',
    'status', 'assigned_to', 'source_url', 'utm_source', 'utm_medium', 'utm_campaign',
    'ip_hash', 'user_agent', 'whatsapp_opened_at',
])]
class QuoteRequest extends Model
{
    /** @use HasFactory<QuoteRequestFactory> */
    use HasFactory, KeptWhileUsed, LogsActivity;

    protected $attributes = [
        'status' => 'new',
    ];

    protected function casts(): array
    {
        return [
            'product_snapshot' => 'array',
            'quantity_mt' => 'decimal:2',
            'status' => QuoteStatus::class,
            'incoterm' => Incoterm::class,
            'payment_terms' => PaymentTerms::class,
            'consent_at' => 'datetime',
            'offers_consent_at' => 'datetime',
            'whatsapp_opened_at' => 'datetime',
        ];
    }

    /** Only the pipeline is logged; the customer's details stay out of the activity log. */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['status', 'assigned_to', 'whatsapp_opened_at'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('quotes');
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    /** @return BelongsTo<ProductCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class)->withTrashed();
    }

    /** @return BelongsTo<Media, $this> */
    public function media(): BelongsTo
    {
        return $this->belongsTo(Media::class);
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /**
     * The merchant's company, once they have confirmed their phone (App\Merchants\MerchantAccount).
     *
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return HasMany<Order, $this> what was agreed from this request */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /** @return HasMany<QuoteOffer, $this> the prices we sent, the newest first */
    public function offers(): HasMany
    {
        return $this->hasMany(QuoteOffer::class)->latest('revision');
    }

    /** @return HasOne<QuoteOffer, $this> the price that counts */
    public function latestOffer(): HasOne
    {
        return $this->hasOne(QuoteOffer::class)->ofMany('revision', 'max');
    }

    /** @return HasMany<QuoteNote, $this> */
    public function notes(): HasMany
    {
        return $this->hasMany(QuoteNote::class)->latest();
    }

    /**
     * Everything but spam.
     *
     * @param  Builder<self>  $query
     */
    public function scopeGenuine(Builder $query): void
    {
        $query->where('status', '!=', QuoteStatus::Spam);
    }

    /** @param Builder<self> $query */
    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', [QuoteStatus::New, QuoteStatus::Contacted, QuoteStatus::OfferSent]);
    }

    /** The bot asks which country the goods go to. The website's form has the client's own country, beside a place that can be anywhere. */
    public function namesDeliveryCountry(): bool
    {
        return $this->source_url === null;
    }

    public function countryName(?string $locale = null): string
    {
        return Countries::name($this->country_iso3, $locale);
    }

    /** The grade's name as the customer saw it, falling back to the live record. */
    public function productName(): string
    {
        if (filled($this->product_snapshot['name'] ?? null)) {
            return (string) $this->product_snapshot['name'];
        }

        return $this->product_id ? (string) $this->product?->localized('name', $this->locale)->text : '';
    }

    /** "5,000 MT", formatted for the request's language. */
    public function quantityLabel(?string $locale = null): string
    {
        $locale ??= $this->locale;
        $number = rtrim(rtrim(number_format((float) $this->quantity_mt, 2, '.', ','), '0'), '.');

        return $number.' '.__('ui.units.mt', [], $locale);
    }

    /** It became an order. */
    public function isUsed(): bool
    {
        return Order::query()->where('quote_request_id', $this->id)->exists();
    }
}
