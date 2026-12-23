<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Enums\Source;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Money handed over for a trip, to the driver or their cargo company. Written only by the
 * actions in App\Shipments\Pay; a wrong one is voided and stays.
 *
 * @property PaymentMethod $method
 * @property Source $source
 * @property string $amount
 * @property Carbon $paid_on
 * @property Carbon|null $voided_at
 */
#[Fillable(['shipment_id', 'amount', 'currency', 'method', 'reference', 'note', 'paid_on', 'source', 'created_by', 'voided_at', 'voided_by', 'void_reason'])]
class DriverPayment extends Model
{
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'method' => PaymentMethod::class,
            'source' => Source::class,
            'paid_on' => 'date',
            'voided_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Shipment, $this> */
    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @param Builder<DriverPayment> $query those that were not voided */
    public function scopeCounted(Builder $query): void
    {
        $query->whereNull('voided_at');
    }

    public function isVoid(): bool
    {
        return $this->voided_at !== null;
    }
}
