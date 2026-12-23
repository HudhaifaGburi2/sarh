<?php

namespace App\Models;

use App\Enums\Source;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Where the truck was at a moment of its trip. Kept until 90 days after it (trips:forget).
 *
 * @property Source $source
 * @property Carbon $recorded_at
 */
#[Fillable(['shipment_id', 'latitude', 'longitude', 'accuracy_m', 'source', 'recorded_at'])]
class ShipmentLocation extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['source' => Source::class, 'recorded_at' => 'datetime'];
    }

    /** @return BelongsTo<Shipment, $this> */
    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class);
    }

    public function mapUrl(): string
    {
        return "https://www.google.com/maps/search/?api=1&query={$this->latitude},{$this->longitude}";
    }
}
