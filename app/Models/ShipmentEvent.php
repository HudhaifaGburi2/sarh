<?php

namespace App\Models;

use App\Enums\ShipmentEventType;
use App\Enums\ShipmentStatus;
use App\Enums\Source;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * One thing that happened on a trip. History is only ever added to: a mistake is put right
 * by a new row.
 *
 * @property ShipmentEventType $type
 * @property ShipmentStatus|null $from_status
 * @property ShipmentStatus|null $to_status
 * @property Source $source
 * @property Carbon $occurred_at
 * @property Carbon $created_at
 */
#[Fillable(['shipment_id', 'type', 'from_status', 'to_status', 'site_id', 'latitude', 'longitude', 'accuracy_m', 'user_id', 'source', 'note', 'occurred_at'])]
class ShipmentEvent extends Model
{
    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('A shipment event is never changed.'));
        static::deleting(fn () => throw new LogicException('A shipment event is never deleted.'));
    }

    protected function casts(): array
    {
        return [
            'type' => ShipmentEventType::class,
            'from_status' => ShipmentStatus::class,
            'to_status' => ShipmentStatus::class,
            'source' => Source::class,
            'occurred_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Shipment, $this> */
    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class);
    }

    /** @return BelongsTo<Site, $this> */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function mapUrl(): ?string
    {
        return $this->latitude !== null ? "https://www.google.com/maps/search/?api=1&query={$this->latitude},{$this->longitude}" : null;
    }
}
