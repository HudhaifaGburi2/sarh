<?php

namespace App\Models;

use App\Enums\PointReason;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * One line of a driver's points. Written only by App\Loyalty, and never changed.
 *
 * @property PointReason $reason
 * @property Carbon $created_at
 */
#[Fillable(['driver_id', 'reason', 'points', 'shipment_id', 'invited_driver_id', 'loyalty_request_id', 'note', 'created_by'])]
class LoyaltyEntry extends Model
{
    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Points are never changed: add a correction.'));
        static::deleting(fn () => throw new LogicException('Points are never deleted: add a correction.'));
    }

    protected function casts(): array
    {
        return ['reason' => PointReason::class, 'points' => 'integer'];
    }

    /** @return BelongsTo<Driver, $this> */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    /** @return BelongsTo<Shipment, $this> */
    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class);
    }

    /** @return BelongsTo<LoyaltyRequest, $this> */
    public function request(): BelongsTo
    {
        return $this->belongsTo(LoyaltyRequest::class, 'loyalty_request_id');
    }

    /** @return BelongsTo<Driver, $this> the one who came by this driver's invitation */
    public function invited(): BelongsTo
    {
        return $this->belongsTo(Driver::class, 'invited_driver_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
