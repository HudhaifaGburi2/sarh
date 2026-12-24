<?php

namespace App\Models;

use App\WeighSlips\SlipFacts;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * القبان: the factory's scale says how much was really loaded (ADR 0019). Changed only by
 * App\WeighSlips\RecordWeighSlip, and counts once a person confirmed it.
 *
 * @property Carbon|null $weighed_on
 * @property Carbon|null $confirmed_at
 */
#[Fillable(['shipment_id', 'slip_no', 'weighed_on', 'driver_name', 'plate', 'empty_kg', 'total_kg', 'net_kg', 'confirmed_by', 'confirmed_at'])]
class WeighSlip extends Model
{
    protected function casts(): array
    {
        return ['weighed_on' => 'date', 'empty_kg' => 'integer', 'total_kg' => 'integer', 'net_kg' => 'integer', 'confirmed_at' => 'datetime'];
    }

    /** @return BelongsTo<Shipment, $this> */
    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class);
    }

    /** @return BelongsTo<User, $this> */
    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function isConfirmed(): bool
    {
        return $this->confirmed_at !== null;
    }

    public function facts(): SlipFacts
    {
        return new SlipFacts($this->slip_no, $this->weighed_on?->toDateString(), $this->empty_kg, $this->total_kg, $this->net_kg, $this->driver_name, $this->plate);
    }
}
