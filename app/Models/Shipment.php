<?php

namespace App\Models;

use App\Enums\CertificateStatus;
use App\Enums\PayState;
use App\Enums\ShipmentPaperKind;
use App\Enums\ShipmentStatus;
use App\Enums\SiteType;
use App\Enums\TrucksBy;
use App\Support\Money;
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
 * @property Carbon|null $expected_on
 * @property Carbon|null $assigned_at
 * @property Carbon|null $departed_at
 * @property Carbon|null $delivered_at
 * @property Carbon|null $closed_at
 * @property bool|null $seals_intact
 * @property Carbon|null $delivery_confirmed_at
 * @property numeric-string|null $driver_fee
 * @property numeric-string|null $driver_rate
 * @property numeric-string|null $factory_rate
 * @property numeric-string|null $factory_due
 * @property numeric-string $driver_paid
 * @property Carbon|null $driver_paid_at
 * @property Carbon|null $late_told_at
 */
#[Fillable([
    'tracking_no', 'order_id', 'load_id', 'product_id', 'loading_site_id', 'destination_site_id', 'border_site_id', 'driver_id', 'vehicle_id',
    'plate', 'trailer_plate', 'carrier_id', 'status', 'planned_kg', 'planned_loading_on', 'expected_on', 'driver_fee', 'driver_rate', 'driver_fee_currency', 'factory_rate', 'factory_less_kg', 'factory_due',
    'assigned_at', 'departed_at', 'delivered_at', 'closed_at', 'received_kg', 'seals_intact', 'delivery_note', 'delivery_confirmed_at', 'delivery_confirmed_by',
    'driver_paid', 'driver_paid_at',
])]
class Shipment extends Model
{
    /** @use HasFactory<ShipmentFactory> */
    use HasFactory;

    protected $attributes = ['status' => 'planned', 'driver_fee_currency' => 'USD', 'driver_paid' => '0.00'];

    protected static function booted(): void
    {
        // A trader who brings the trucks pays the drivers too.
        static::saving(function (Shipment $its): void {
            if (($its->driver_fee ?? $its->driver_rate) !== null && $its->order_id !== null && $its->order()->where('trucks_by', TrucksBy::Trader)->exists()) {
                $its->driver_fee = $its->driver_rate = null;
            }
        });
    }

    protected function casts(): array
    {
        return [
            'status' => ShipmentStatus::class,
            'planned_kg' => 'integer',
            'planned_loading_on' => 'date',
            'expected_on' => 'date',
            'driver_fee' => 'decimal:2',
            'assigned_at' => 'datetime',
            'departed_at' => 'datetime',
            'delivered_at' => 'datetime',
            'closed_at' => 'datetime',
            'received_kg' => 'integer',
            'seals_intact' => 'boolean',
            'delivery_confirmed_at' => 'datetime',
            'driver_rate' => 'decimal:2',
            'factory_rate' => 'decimal:2',
            'factory_less_kg' => 'integer',
            'factory_due' => 'decimal:2',
            'driver_paid' => 'decimal:2',
            'driver_paid_at' => 'datetime',
            'late_told_at' => 'datetime',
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

    /** @return BelongsTo<Site, $this> where it leaves the country, once we know it */
    public function border(): BelongsTo
    {
        return $this->belongsTo(Site::class, 'border_site_id')->withTrashed();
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

    /** @return HasOne<WeighSlip, $this> القبان; counts once it is confirmed */
    public function weighSlip(): HasOne
    {
        return $this->hasOne(WeighSlip::class);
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

    /** @return HasMany<CustomsClearance, $this> one for each border and direction */
    public function clearances(): HasMany
    {
        return $this->hasMany(CustomsClearance::class);
    }

    /** @return HasMany<DriverPayment, $this> voided ones too, the newest first */
    public function payments(): HasMany
    {
        return $this->hasMany(DriverPayment::class)->latest('paid_on')->latest('id');
    }

    /** @return HasMany<ShipmentLocation, $this> */
    public function locations(): HasMany
    {
        return $this->hasMany(ShipmentLocation::class);
    }

    /** @return HasOne<ShipmentLocation, $this> where the truck was last seen */
    public function lastLocation(): HasOne
    {
        return $this->hasOne(ShipmentLocation::class)->latestOfMany('recorded_at');
    }

    /** @return BelongsTo<User, $this> */
    public function deliveryConfirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delivery_confirmed_by');
    }

    /** By the ton, and our staff have not confirmed what the factory's scale says: the fee may still change. */
    public function isFeeEstimated(): bool
    {
        return $this->driver_rate !== null && ! $this->weighSlip?->isConfirmed();
    }

    /** For our staff: "1,250 USD", or "30 USD × t = 1,020 USD". */
    public function feeText(): string
    {
        $fee = Money::isolated($this->driver_fee, $this->driver_fee_currency);

        return $this->driver_rate === null ? $fee : Money::isolated($this->driver_rate, $this->driver_fee_currency).' '.__('pay.per_ton').($this->isFeeEstimated() ? ' ≈ ' : ' = ').$fee;
    }

    /** @return numeric-string what is left of the fee */
    public function unpaid(): string
    {
        return bcsub($this->driver_fee ?? '0', $this->driver_paid, 2);
    }

    /** @return numeric-string what we still owe: nothing more for a cancelled trip */
    public function owed(): string
    {
        return $this->status === ShipmentStatus::Cancelled ? '0.00' : $this->unpaid();
    }

    public function payState(): PayState
    {
        $hasPaid = bccomp($this->driver_paid, '0', 2) > 0;

        return match (true) {
            $this->driver_fee === null => PayState::None,
            $this->driver_paid_at !== null => PayState::Paid,
            $this->status === ShipmentStatus::Cancelled, bccomp($this->driver_fee, '0', 2) === 0 => $hasPaid ? PayState::Part : PayState::None,
            ! $this->isDelivered() => PayState::Later,
            default => $hasPaid ? PayState::Part : PayState::Due,
        };
    }

    public function isDelivered(): bool
    {
        return in_array($this->status, [ShipmentStatus::Delivered, ShipmentStatus::Closed], true);
    }

    /** @param Builder<Shipment> $query delivered, and the driver still has money to get */
    public function scopePayDue(Builder $query): void
    {
        $query->whereIn('status', [ShipmentStatus::Delivered, ShipmentStatus::Closed])->whereColumn('driver_paid', '<', 'driver_fee');
    }

    /** What was loaded: the net weight of the factory's scale (القبان) when it is confirmed, else what the confirmed بوجر says. What waits for a look proves nothing yet. */
    public function loadedKg(): ?int
    {
        return match (true) {
            (bool) $this->weighSlip?->isConfirmed() => $this->weighSlip->net_kg,
            (bool) $this->certificate?->isConfirmed() => $this->certificate->net_kg,
            default => null,
        };
    }

    /** What the manufacturer loaded and the customer did not get. Less than zero when they weighed more; null when one weight is missing. */
    public function shortageKg(): ?int
    {
        $loaded = $this->loadedKg();

        return $loaded === null || $this->received_kg === null ? null : $loaded - $this->received_kg;
    }

    /** "0.3": of the loaded weight. */
    public function shortagePercent(): float
    {
        return round(100 * max(0, (int) $this->shortageKg()) / max(1, (int) $this->loadedKg()), 2);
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
