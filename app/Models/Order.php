<?php

namespace App\Models;

use App\Enums\Incoterm;
use App\Enums\LoadStatus;
use App\Enums\OrderStatus;
use App\Enums\ShipmentStatus;
use App\Enums\TrucksBy;
use App\Support\References;
use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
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
 * @property TrucksBy $trucks_by
 * @property Incoterm|null $incoterm
 */
#[Fillable(['merchant_id', 'quote_request_id', 'contract_reference', 'product_id', 'quantity_kg', 'loading_site_id', 'trucks_by', 'destination_site_id', 'incoterm', 'status', 'notes'])]
class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use HasFactory, LogsActivity;

    protected $attributes = ['status' => 'confirmed', 'trucks_by' => 'us'];

    protected static function booted(): void
    {
        static::creating(function (Order $order): void {
            $order->reference ??= References::next('OR');
        });
    }

    protected function casts(): array
    {
        return ['status' => OrderStatus::class, 'trucks_by' => TrucksBy::class, 'incoterm' => Incoterm::class, 'quantity_kg' => 'integer'];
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

    /** @return BelongsTo<Site, $this> the one factory it is loaded at: that of its contract (ADR 0029) */
    public function loadingSite(): BelongsTo
    {
        return $this->belongsTo(Site::class, 'loading_site_id')->withTrashed();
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

    /** @return Collection<int, Shipment> its trucks but the cancelled ones; asked anew each time, unless a list has loaded them all */
    private function trips(): Collection
    {
        $all = $this->relationLoaded('shipments') ? $this->shipments->loadMissing(['weighSlip', 'certificate']) : $this->shipments()->with(['weighSlip', 'certificate'])->get();

        return $all->where('status', '!=', ShipmentStatus::Cancelled);
    }

    /** Kilograms on trucks that were not cancelled: what is already arranged. What was loaded counts, or the plan until then. */
    public function arrangedKg(): int
    {
        return (int) $this->trips()->sum(fn (Shipment $trip): int => $trip->loadedKg() ?? $trip->planned_kg);
    }

    /** Kilograms on places that are announced and that no driver has taken yet. */
    public function announcedKg(): int
    {
        return (int) ($this->relationLoaded('loads') ? $this->loads : $this->loads()->get())->filter(fn (Load $load): bool => $load->status->isRunning() || $load->status === LoadStatus::Scheduled)
            ->sum(fn (Load $load): int => $load->openKg());
    }

    /** What nobody has arranged or announced yet. Less than zero when there is more than was ordered. */
    public function leftKg(): int
    {
        return $this->quantity_kg - $this->arrangedKg() - $this->announcedKg();
    }

    /** Trucks of this weight that the order has no need of, if $kg more is sent. Part of a last truck is no truck too many. */
    public function trucksTooMany(int $kg, int $perTruck): int
    {
        return max(0, intdiv($kg - $this->leftKg(), max(1, $perTruck)));
    }

    /** All of it has arrived and nothing more is on its way: what is missing is less than half a truck. */
    public function hasArrived(): bool
    {
        $trips = $this->trips();

        return $trips->isNotEmpty() && $trips->every(fn (Shipment $trip): bool => $trip->isDelivered()) && $this->announcedKg() === 0
            && $this->quantity_kg - $this->arrangedKg() < $trips->avg('planned_kg') / 2;
    }

    /** The trader sends their own trucks and pays their drivers (ADR 0030). */
    public function bringsTrucks(): bool
    {
        return $this->trucks_by === TrucksBy::Trader;
    }

    /** Someone was told of it: another client or product would leave trucks on the wrong contract. */
    public function hasTrucks(): bool
    {
        return $this->loads()->where('status', '!=', LoadStatus::Cancelled)->exists() || $this->shipments()->where('status', '!=', ShipmentStatus::Cancelled)->exists();
    }
}
