<?php

namespace App\Models;

use App\Enums\OrganizationStatus;
use App\Enums\OrganizationType;
use App\Support\PublicId;
use Database\Factories\OrganizationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A company we work with: a merchant (buys from us), a manufacturer (we load at its sites),
 * a carrier (a cargo company whose drivers work with us) or a customs broker.
 *
 * @property string $public_id the random part of its code
 * @property-read string $code what stands in an address: the random part and the letter of its type
 * @property OrganizationType $type
 * @property OrganizationStatus $status
 * @property bool $contact_unproven they registered with Google and typed the phone: nobody has shown that it is theirs
 * @property int|null $fleet_size how many trucks a cargo company says it has
 */
#[Fillable(['type', 'name', 'country_iso3', 'registration_no', 'licence_no', 'fleet_size', 'contact_name', 'contact_phone_e164', 'contact_unproven', 'status', 'notes'])]
class Organization extends Model
{
    /** @use HasFactory<OrganizationFactory> */
    use HasFactory, SoftDeletes;

    protected $attributes = ['status' => 'pending'];

    protected static function booted(): void
    {
        self::creating(PublicId::give(...));
    }

    protected function casts(): array
    {
        return ['type' => OrganizationType::class, 'status' => OrganizationStatus::class, 'fleet_size' => 'integer', 'contact_unproven' => 'boolean'];
    }

    /** The letter follows the type. Links with the letter of before still open: Partners::byCode() reads only the random part. */
    protected function getCodeAttribute(): string
    {
        return $this->public_id.$this->type->letter();
    }

    /** @return BelongsToMany<User, $this> */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('role')->withTimestamps();
    }

    /** @return HasMany<Site, $this> */
    public function sites(): HasMany
    {
        return $this->hasMany(Site::class);
    }

    /** @return HasMany<Driver, $this> */
    public function drivers(): HasMany
    {
        return $this->hasMany(Driver::class);
    }

    /** @return HasMany<QuoteRequest, $this> */
    public function quoteRequests(): HasMany
    {
        return $this->hasMany(QuoteRequest::class);
    }

    /**
     * The contact has this phone, and not only because somebody typed it (ADR 0031).
     *
     * @param  Builder<Organization>  $query
     */
    public function scopeWithContact(Builder $query, string $phoneE164): void
    {
        $query->where('contact_phone_e164', $phoneE164)->where('contact_unproven', false);
    }

    /** @param Builder<Organization> $query */
    public function scopeApproved(Builder $query, OrganizationType $type): void
    {
        $query->where('type', $type)->where('status', OrganizationStatus::Approved);
    }
}
