<?php

namespace App\Models;

use App\Enums\RewardKind;
use Database\Factories\LoyaltyRewardFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Something a driver can choose for their points.
 *
 * @property RewardKind $kind
 * @property string $cost_usd
 */
#[Fillable(['name_ar', 'name_en', 'kind', 'points', 'cost_usd', 'stock', 'is_active'])]
class LoyaltyReward extends Model
{
    /** @use HasFactory<LoyaltyRewardFactory> */
    use HasFactory, SoftDeletes;

    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return ['kind' => RewardKind::class, 'points' => 'integer', 'cost_usd' => 'decimal:2', 'stock' => 'integer', 'is_active' => 'boolean'];
    }

    /** @return HasMany<LoyaltyRequest, $this> */
    public function requests(): HasMany
    {
        return $this->hasMany(LoyaltyRequest::class);
    }

    public function name(?string $locale = null): string
    {
        return ($locale ?? app()->getLocale()) === 'ar' || blank($this->name_en) ? $this->name_ar : $this->name_en;
    }

    /** @param Builder<LoyaltyReward> $query */
    public function scopeOffered(Builder $query): void
    {
        $query->where('is_active', true)->where(fn (Builder $any) => $any->whereNull('stock')->orWhere('stock', '>', 0));
    }
}
