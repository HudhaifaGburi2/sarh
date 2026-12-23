<?php

namespace App\Models;

use App\Enums\RewardStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A driver chose a reward. The points are taken at once and go back when it is refused or
 * called off. Changed only by App\Loyalty.
 *
 * @property RewardStatus $status
 * @property string $cost_usd
 * @property Carbon $created_at
 * @property Carbon|null $handled_at
 * @property Carbon|null $given_at
 */
#[Fillable(['driver_id', 'loyalty_reward_id', 'points', 'cost_usd', 'status', 'note', 'handled_by', 'handled_at', 'given_at'])]
class LoyaltyRequest extends Model
{
    protected $attributes = ['status' => 'requested'];

    protected function casts(): array
    {
        return ['status' => RewardStatus::class, 'points' => 'integer', 'cost_usd' => 'decimal:2', 'handled_at' => 'datetime', 'given_at' => 'datetime'];
    }

    /** @return BelongsTo<Driver, $this> */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    /** @return BelongsTo<LoyaltyReward, $this> */
    public function reward(): BelongsTo
    {
        return $this->belongsTo(LoyaltyReward::class, 'loyalty_reward_id')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }
}
