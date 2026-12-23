<?php

namespace App\Models;

use App\Enums\Incoterm;
use App\Enums\OrderStatus;
use App\Enums\ShipmentStatus;
use App\Support\References;
use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * What a merchant bought. It is carried by many trucks, announced in one round or more.
 *
 * @property OrderStatus $status
 * @property Incoterm|null $incoterm
 */
#[Fillable(['merchant_id', 'quote_request_id', 'contract_reference', 'product_id', 'quantity_kg', 'destination_site_id', 'incoterm', 'status', 'notes'])]
class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use HasFactory, LogsActivity;

    protected $attributes = ['status' => 'confirmed'];

    protected static function booted(): void
    {
        static::creating(function (Order $order): void {
            $order->reference ??= References::next('OR');
        });
    }

    protected function casts(): array
    {
        return ['status' => OrderStatus::class, 'incoterm' => Incoterm::class, 'quantity_kg' => 'integer'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()->dontLogEmptyChanges()->useLogName('orders');
    }

    /** @return BelongsTo<Organization, $this> */
    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'merchant_id')->withTrashed();
    }

    /** @return BelongsTo<QuoteRequest, $this> */
    public function quoteRequest(): BelongsTo
    {
        return $this->belongsTo(QuoteRequest::class);
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    /** @return BelongsTo<Site, $this> */
    public function destination(): BelongsTo
    {
        return $this->belongsTo(Site::class, 'destination_site_id')->withTrashed();
    }

    /** @return HasMany<Load, $this> */
    public function loads(): HasMany
    {
        return $this->hasMany(Load::class);
    }

    /** @return HasMany<Shipment, $this> */
    public function shipments(): HasMany
    {
        return $this->hasMany(Shipment::class);
    }

    /** @return HasMany<CustomsPaper, $this> for the customs file of each of its trucks */
    public function customsPapers(): HasMany
    {
        return $this->hasMany(CustomsPaper::class)->latest('id');
    }

    /** Kilograms on trucks that were not cancelled: what is already arranged. */
    public function arrangedKg(): int
    {
        return (int) $this->shipments()->where('status', '!=', ShipmentStatus::Cancelled)->sum('planned_kg');
    }
}
