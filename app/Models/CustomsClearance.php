<?php

namespace App\Models;

use App\Enums\ClearanceStatus;
use App\Enums\CustomsDirection;
use App\Support\PublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * The customs file (التخليص الكمركي) of one truck at one border. Changed only by the actions
 * in App\Customs, which lock the shipment before it.
 *
 * @property string $public_id its code in an address
 * @property ClearanceStatus $status
 * @property CustomsDirection $direction
 * @property numeric-string|null $usual_usd
 * @property numeric-string|null $fee_usd
 * @property Carbon|null $submitted_at
 * @property Carbon|null $cleared_at
 */
#[Fillable(['shipment_id', 'border_site_id', 'direction', 'broker_id', 'declaration_no', 'status', 'remark', 'usual_usd', 'fee_usd', 'external_ref', 'payload', 'submitted_at', 'cleared_at'])]
class CustomsClearance extends Model
{
    protected $attributes = ['status' => 'collecting'];

    protected static function booted(): void
    {
        self::creating(PublicId::give(...));
    }

    protected function casts(): array
    {
        return [
            'status' => ClearanceStatus::class,
            'direction' => CustomsDirection::class,
            'usual_usd' => 'decimal:2',
            'fee_usd' => 'decimal:2',
            'payload' => 'array',
            'submitted_at' => 'datetime',
            'cleared_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Shipment, $this> */
    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class);
    }

    /** @return BelongsTo<Site, $this> */
    public function border(): BelongsTo
    {
        return $this->belongsTo(Site::class, 'border_site_id')->withTrashed();
    }

    /** @return BelongsTo<Organization, $this> null when we clear it ourselves */
    public function broker(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'broker_id')->withTrashed();
    }

    /** @return HasMany<CustomsPaper, $this> this truck's own, the newest first */
    public function papers(): HasMany
    {
        return $this->hasMany(CustomsPaper::class)->latest('id');
    }

    /** @param Builder<CustomsClearance> $query */
    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', ClearanceStatus::open());
    }

    /** @return numeric-string|null what we did not pay, compared with what it cost before; null while one of the two is not known */
    public function savedUsd(): ?string
    {
        return $this->usual_usd === null || $this->fee_usd === null || $this->status !== ClearanceStatus::Cleared ? null : bcsub($this->usual_usd, $this->fee_usd, 2);
    }
}
