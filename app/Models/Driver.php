<?php

namespace App\Models;

use App\Enums\DriverDocument;
use App\Enums\DriverStatus;
use App\Enums\Governorate;
use App\Enums\PaymentMethod;
use App\Enums\ProductFamily;
use App\Enums\TruckOwnership;
use Database\Factories\DriverFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\AsEnumCollection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * A driver's file. ID numbers are in DriverPrivateDetail, document photos in the media
 * library on the private disk (App\Enums\DriverDocument).
 *
 * @property DriverStatus $status
 * @property string $country_iso3 where the driver and their truck are from (App\Drivers\HomeCountry)
 * @property Governorate|null $governorate
 * @property PaymentMethod|null $pay_method how the driver wants to be paid; the number is in DriverPrivateDetail
 * @property Carbon|null $pay_changed_at
 * @property Collection<int, ProductFamily>|null $carries whole families, also what the catalogue does not have yet (ADR 0024)
 * @property Carbon|null $birth_date
 * @property Carbon|null $licence_expires_on
 * @property Carbon|null $passport_expires_on
 * @property Carbon|null $consent_at
 * @property Carbon|null $reading_consent_at
 * @property Carbon|null $submitted_at
 * @property Carbon|null $reviewed_at
 */
#[Fillable([
    'user_id', 'organization_id', 'vehicle_id', 'full_name', 'country_iso3', 'birth_date', 'birth_place', 'governorate',
    'licence_class', 'licence_expires_on', 'passport_expires_on', 'status', 'rejection_reason', 'is_available', 'pay_method', 'pay_changed_at', 'carries',
    'consent_at', 'reading_consent_at', 'consent_version', 'submitted_at', 'reviewed_by', 'reviewed_at',
])]
class Driver extends Model implements HasMedia
{
    /** @use HasFactory<DriverFactory> */
    use HasFactory, InteractsWithMedia, LogsActivity;

    public const DISK = 'local';

    protected $attributes = ['status' => 'draft', 'is_available' => false, 'country_iso3' => 'IRQ'];

    protected function casts(): array
    {
        return [
            'status' => DriverStatus::class,
            'governorate' => Governorate::class,
            'pay_method' => PaymentMethod::class,
            'pay_changed_at' => 'datetime',
            'carries' => AsEnumCollection::of(ProductFamily::class),
            'birth_date' => 'date',
            'licence_expires_on' => 'date',
            'passport_expires_on' => 'date',
            'is_available' => 'boolean',
            'via_trader' => 'boolean',
            'consent_at' => 'datetime',
            'reading_consent_at' => 'datetime',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    /** The decisions, never the personal details. */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['status', 'rejection_reason', 'organization_id', 'vehicle_id', 'reviewed_by'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('drivers');
    }

    public function registerMediaCollections(): void
    {
        foreach (DriverDocument::cases() as $document) {
            $this->addMediaCollection($document->value)->useDisk(self::DISK)->singleFile();
        }
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Organization, $this> the cargo company; null for an independent driver */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class)->withTrashed();
    }

    /** @return BelongsTo<Vehicle, $this> */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    /** @return HasOne<DriverPrivateDetail, $this> */
    public function privateDetails(): HasOne
    {
        return $this->hasOne(DriverPrivateDetail::class);
    }

    /** @return HasMany<DriverReading, $this> papers read from photos */
    public function readings(): HasMany
    {
        return $this->hasMany(DriverReading::class);
    }

    /** @return BelongsToMany<Product, $this> what the driver can carry */
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class);
    }

    /** They chose this product, or everything of its family. */
    public function canCarry(Product $product): bool
    {
        $family = $product->category?->family;

        return $this->products->contains($product->id) || ($family !== null && $this->carries?->contains($family));
    }

    /**
     * The same question to the database.
     *
     * @param  Builder<self>  $query
     */
    public function scopeCarrying(Builder $query, Product $product): void
    {
        $family = $product->category?->family;

        $query->where(fn (Builder $any) => $any->whereHas('products', fn (Builder $its) => $its->whereKey($product->id))
            ->when($family, fn (Builder $or) => $or->orWhereJsonContains('carries', $family->value)));
    }

    /** @return list<string> what they carry, for people: the families, then single products of the others */
    public function carriedNames(): array
    {
        $families = $this->carries ?? collect();
        $this->loadMissing('products.category');

        return [
            ...$families->map(fn (ProductFamily $family): string => $family->getLabel()),
            ...$this->products->reject(fn (Product $product): bool => $families->contains($product->category?->family))->map(fn (Product $product): string => $product->localized('name')->text),
        ];
    }

    /** @return HasMany<Shipment, $this> */
    public function shipments(): HasMany
    {
        return $this->hasMany(Shipment::class);
    }

    /** @return HasMany<LoadPlace, $this> */
    public function places(): HasMany
    {
        return $this->hasMany(LoadPlace::class);
    }

    /** @return HasMany<LoyaltyEntry, $this> */
    public function loyaltyEntries(): HasMany
    {
        return $this->hasMany(LoyaltyEntry::class);
    }

    /** @return HasMany<LoyaltyRequest, $this> */
    public function loyaltyRequests(): HasMany
    {
        return $this->hasMany(LoyaltyRequest::class);
    }

    /** @return BelongsTo<Driver, $this> the driver whose invitation they followed */
    public function inviter(): BelongsTo
    {
        return $this->belongsTo(self::class, 'invited_by_id');
    }

    /** The trip the driver is on now. The database allows only one. */
    public function liveTrip(): ?Shipment
    {
        return $this->shipments()->live()->first();
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** @return list<string> alpha-3 codes of the countries the driver goes to */
    public function destinations(): array
    {
        return DB::table('driver_destinations')->where('driver_id', $this->getKey())->pluck('country_iso3')
            ->sortBy(fn (string $code): int => (int) array_search($code, config('sarh.driver_countries'), true))->values()->all();
    }

    /** Inside Iraq, outside it, or both: a key of logistics.works, as the driver answered it in the chat. */
    public function worksWhere(): ?string
    {
        $countries = $this->destinations();
        $outside = array_diff($countries, ['IRQ']) !== [];

        return match (true) {
            $countries === [] => null,
            ! $outside => 'inside',
            in_array('IRQ', $countries, true) => 'both',
            default => 'outside',
        };
    }

    /** @param array<int, string> $countries */
    public function syncDestinations(array $countries): void
    {
        DB::transaction(function () use ($countries): void {
            DB::table('driver_destinations')->where('driver_id', $this->getKey())->delete();
            DB::table('driver_destinations')->insert(array_map(
                fn (string $code): array => ['driver_id' => $this->getKey(), 'country_iso3' => $code],
                array_values(array_unique($countries)),
            ));
        });
    }

    public function document(DriverDocument $document): ?Media
    {
        $media = $this->getFirstMedia($document->value);

        return $media instanceof Media ? $media : null;
    }

    /** @return array<string, Carbon|null> when each paper runs out, by its key in logistics.expiry; null when we do not know */
    public function expiries(): array
    {
        return [
            'registration' => $this->vehicle?->registration_expires_on,
            'licence' => $this->licence_expires_on,
            'insurance' => $this->vehicle?->insurance_expires_on,
            'passport' => $this->passport_expires_on,
        ];
    }

    /** The truck belongs to someone who is neither the driver nor a partner company. */
    public function drivesForOwner(): bool
    {
        return $this->vehicle?->ownership === TruckOwnership::Other;
    }

    /**
     * The first of the driver's papers to run out, with its date.
     *
     * @return array{0: string, 1: Carbon}|null
     */
    public function nextExpiry(): ?array
    {
        $dates = array_filter($this->expiries());

        if ($dates === []) {
            return null;
        }

        uasort($dates, fn (Carbon $a, Carbon $b): int => $a <=> $b);

        return [(string) array_key_first($dates), $dates[array_key_first($dates)]];
    }
}
