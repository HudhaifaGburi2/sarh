<?php

namespace App\Models;

use App\Enums\LoadAudience;
use App\Enums\LoadStatus;
use App\Enums\PlaceStatus;
use App\Enums\TruckBody;
use App\Enums\TrucksBy;
use App\Shipments\Pay\TonPay;
use Database\Factories\LoadFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * An announcement to drivers: a product, a road and a number of trucks. Drivers know it by
 * its number, "النقلة 125", which is its id. Places are given out only by App\Loads.
 *
 * @property LoadStatus $status
 * @property LoadAudience $audience
 * @property TruckBody $truck_body the truck it needs
 * @property Carbon $loading_from
 * @property Carbon $loading_to
 * @property Carbon|null $publish_at
 * @property Carbon|null $opened_at
 * @property Carbon|null $public_at
 * @property Carbon|null $closes_at
 * @property Carbon|null $filled_at
 * @property string|null $driver_fee
 * @property numeric-string|null $driver_rate for one ton; null when the whole trip has one amount
 */
#[Fillable([
    'order_id', 'product_id', 'truck_body', 'loading_site_id', 'destination_site_id', 'border_site_id', 'total_quantity_kg', 'show_total_quantity',
    'trucks_needed', 'planned_kg_per_truck', 'driver_fee', 'driver_rate', 'driver_fee_currency', 'factory_rate', 'loading_from', 'loading_to',
    'audience', 'early_access', 'publish_at', 'closes_at', 'show_full_hours', 'note', 'created_by',
])]
class Load extends Model
{
    /** @use HasFactory<LoadFactory> */
    use HasFactory, LogsActivity;

    protected $attributes = ['status' => 'draft', 'audience' => 'all', 'truck_body' => 'tank', 'trucks_taken' => 0, 'show_total_quantity' => true, 'show_full_hours' => 48, 'early_access' => false, 'driver_fee_currency' => 'USD'];

    protected static function booted(): void
    {
        // A trader who brings the trucks pays the drivers too.
        static::saving(function (Load $its): void {
            if (($its->driver_fee ?? $its->driver_rate) !== null && $its->order_id !== null && $its->order()->where('trucks_by', TrucksBy::Trader)->exists()) {
                $its->driver_fee = $its->driver_rate = null;
            }

            // By the ton, the fee is what the planned weight would bring: an estimate for lists and totals.
            if ($its->driver_rate !== null) {
                $its->driver_fee = TonPay::amount($its->driver_rate, (int) $its->planned_kg_per_truck);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'status' => LoadStatus::class,
            'audience' => LoadAudience::class,
            'truck_body' => TruckBody::class,
            'total_quantity_kg' => 'integer',
            'show_total_quantity' => 'boolean',
            'trucks_needed' => 'integer',
            'trucks_taken' => 'integer',
            'planned_kg_per_truck' => 'integer',
            'driver_fee' => 'decimal:2',
            'driver_rate' => 'decimal:2',
            'factory_rate' => 'decimal:2',
            'show_full_hours' => 'integer',
            'loading_from' => 'date',
            'loading_to' => 'date',
            'publish_at' => 'datetime',
            'opened_at' => 'datetime',
            'public_at' => 'datetime',
            'early_access' => 'boolean',
            'closes_at' => 'datetime',
            'filled_at' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['status', 'trucks_needed', 'driver_fee', 'driver_rate', 'factory_rate', 'loading_from', 'loading_to', 'closes_at', 'audience', 'show_full_hours'])
            ->logOnlyDirty()->dontLogEmptyChanges()->useLogName('loads');
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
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

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsToMany<Driver, $this> the drivers it is announced to, when not to all */
    public function chosenDrivers(): BelongsToMany
    {
        return $this->belongsToMany(Driver::class);
    }

    /** @return HasMany<LoadPlace, $this> */
    public function places(): HasMany
    {
        return $this->hasMany(LoadPlace::class);
    }

    /** @return HasMany<Shipment, $this> */
    public function shipments(): HasMany
    {
        return $this->hasMany(Shipment::class);
    }

    /**
     * What drivers can still see: open, or full and not hidden yet.
     *
     * @param  Builder<Load>  $query
     */
    public function scopeOnBoard(Builder $query): void
    {
        $query->where(fn (Builder $any) => $any->whereNull('closes_at')->orWhere('closes_at', '>', now()))
            ->where('loading_to', '>=', self::today())
            ->where(fn (Builder $any) => $any
                ->where('status', LoadStatus::Open)
                ->orWhere(fn (Builder $full) => $full->where('status', LoadStatus::Filled)
                    ->whereRaw('filled_at > DATE_SUB(?, INTERVAL show_full_hours HOUR)', [now()])));
    }

    /** Places nobody holds: not taken, and not kept for a driver who was just asked. */
    public function freePlaces(): int
    {
        $kept = $this->places()->where('status', PlaceStatus::Offered)->where('offer_expires_at', '>', now())->count();

        return max(0, $this->trucks_needed - $this->trucks_taken - $kept);
    }

    /** Kilograms that places without a driver stand for. */
    public function openKg(): int
    {
        return max(0, $this->trucks_needed - $this->trucks_taken) * $this->planned_kg_per_truck;
    }

    /** Past its closing time or its last loading day, whether or not the schedule has closed it yet. */
    public function isOver(): bool
    {
        return $this->closes_at?->isPast() || $this->loading_to->toDateString() < self::today();
    }

    /** Loading days are days in Baghdad. */
    public static function today(): string
    {
        return now((string) config('sarh.display_timezone'))->toDateString();
    }
}
