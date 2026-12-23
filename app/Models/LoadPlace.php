<?php

namespace App\Models;

use App\Enums\PlaceStatus;
use App\Enums\Source;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A driver on a load: waiting, offered a place, or holding one (then with a shipment). Changed
 * only by the actions in App\Loads.
 *
 * @property PlaceStatus $status
 * @property Source $source
 * @property bool $is_late
 * @property Carbon|null $offer_expires_at
 * @property Carbon|null $ended_at
 */
#[Fillable(['load_id', 'driver_id', 'vehicle_id', 'shipment_id', 'status', 'offer_expires_at', 'reason', 'is_late', 'source', 'created_by', 'ended_at'])]
class LoadPlace extends Model
{
    protected function casts(): array
    {
        return [
            'status' => PlaceStatus::class,
            'source' => Source::class,
            'is_late' => 'boolean',
            'offer_expires_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Load, $this> */
    public function announcement(): BelongsTo
    {
        return $this->belongsTo(Load::class, 'load_id');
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

    /** @return BelongsTo<Shipment, $this> */
    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class);
    }

    /** @param Builder<LoadPlace> $query */
    public function scopeLive(Builder $query): void
    {
        $query->whereIn('status', PlaceStatus::live());
    }

    /** The trip of this place is over, so the driver is free again. The place stays theirs: a driver has one on a load. */
    public function isDone(): bool
    {
        return $this->status === PlaceStatus::Taken && $this->shipment?->isDelivered();
    }

    /** The place is kept for this driver right now. */
    public function isOfferOpen(): bool
    {
        return $this->status === PlaceStatus::Offered && $this->offer_expires_at?->isFuture();
    }
}
