<?php

namespace App\Models;

use App\Enums\SiteType;
use Database\Factories\SiteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A place on a trip: a manufacturer's loading site, a border, a port, a customer's yard.
 *
 * @property SiteType $type
 */
#[Fillable(['organization_id', 'type', 'name', 'country_iso3', 'city', 'latitude', 'longitude', 'contact_name', 'contact_phone_e164'])]
class Site extends Model
{
    /** @use HasFactory<SiteFactory> */
    use HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return ['type' => SiteType::class];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class)->withTrashed();
    }

    /** @return BelongsToMany<Product, $this> what can be loaded here */
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class);
    }

    /** @return HasMany<Shipment, $this> trucks that loaded here */
    public function shipments(): HasMany
    {
        return $this->hasMany(Shipment::class, 'loading_site_id');
    }

    /** @return HasMany<FactoryPayment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(FactoryPayment::class);
    }

    public function mapUrl(): ?string
    {
        return $this->latitude !== null && $this->longitude !== null
            ? "https://www.google.com/maps/search/?api=1&query={$this->latitude},{$this->longitude}"
            : null;
    }
}
