<?php

namespace App\Models;

use App\Enums\CertificateStatus;
use App\Enums\ShipmentPaperKind;
use App\Enums\ShipmentStatus;
use App\Enums\SiteType;
use Database\Factories\ShipmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * One truck with one load. Its status is the last of its events and is changed only by the
 * actions in App\Shipments; people know it by its tracking number.
 *
 * @property ShipmentStatus $status
 * @property Carbon|null $planned_loading_on
 * @property Carbon|null $assigned_at
 * @property Carbon|null $departed_at
 * @property Carbon|null $delivered_at
 * @property Carbon|null $closed_at
 */
#[Fillable([
    'tracking_no', 'order_id', 'load_id', 'product_id', 'loading_site_id', 'destination_site_id', 'driver_id', 'vehicle_id',
    'plate', 'trailer_plate', 'carrier_id', 'status', 'planned_kg', 'planned_loading_on', 'driver_fee', 'driver_fee_currency',
    'assigned_at', 'departed_at', 'delivered_at', 'closed_at',
])]
class Shipment extends Model
{
    /** @use HasFactory<ShipmentFactory> */
    use HasFactory;

    protected $attributes = ['status' => 'planned', 'driver_fee_currency' => 'USD'];

    protected function casts(): array
    {
        return [
            'status' => ShipmentStatus::class,
            'planned_kg' => 'integer',
            'planned_loading_on' => 'date',
            'driver_fee' => 'decimal:2',
            'assigned_at' => 'datetime',
            'departed_at' => 'datetime',
            'delivered_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'tracking_no';
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<Load, $this> */
    public function announcement(): BelongsTo
    {
        return $this->belongsTo(Load::class, 'load_id');
    }

    /** @return HasOne<LoadPlace, $this> */
    public function place(): HasOne
    {
        return $this->hasOne(LoadPlace::class);
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    /** @return BelongsTo<Site, $this> */
    public function loadingSite(): BelongsTo
    {
        return $this->belongsTo(Site::class, 'loading_site_id')->withTrashed();
    }

    /** @return BelongsTo<Site, $this> */
    public function destination(): BelongsTo
    {
        return $this->belongsTo(Site::class, 'destination_site_id')->withTrashed();
    }

    /** @return BelongsTo<Driver, $this> */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    /** @return BelongsTo<Vehicle, $this> */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    /** @return BelongsTo<Organization, $this> the cargo company the driver worked for on this trip */
    public function carrier(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'carrier_id')->withTrashed();
    }

    /** @return HasMany<ShipmentEvent, $this> in the order things happened */
    public function events(): HasMany
    {
        return $this->hasMany(ShipmentEvent::class)->orderBy('occurred_at')->orderBy('id');
    }

    /** @return HasOne<LoadingCertificate, $this> البوجر that counts; a void one does not */
    public function certificate(): HasOne
    {
        return $this->hasOne(LoadingCertificate::class)->where('status', '!=', CertificateStatus::Void);
    }

    /** @return HasMany<ShipmentPaper, $this> photos of its papers, the newest first */
    public function papers(): HasMany
    {
        return $this->hasMany(ShipmentPaper::class)->latest('id');
    }

    /** The photo that counts: the last one of its kind. */
    public function paper(ShipmentPaperKind $kind): ?ShipmentPaper
    {
        return $this->papers->firstWhere('kind', $kind);
    }

    /** Whose certificate numbers and seals these are. */
    public function issuer(): string
    {
        return $this->loadingSite->organization_id ? "org:{$this->loadingSite->organization_id}" : "site:{$this->loading_site_id}";
    }

    /** Manufacturers give one. A port, a store or our own yard does not. */
    public function needsCertificate(): bool
    {
        return $this->loadingSite->type === SiteType::Manufacturer;
    }

    /** @param Builder<Shipment> $query */
    public function scopeLive(Builder $query): void
    {
        $query->whereIn('status', ShipmentStatus::live());
    }

    /** The road leaves the country, so the trip has a border. */
    public function crossesBorder(): bool
    {
        return $this->loadingSite->country_iso3 !== $this->destination->country_iso3;
    }
}
