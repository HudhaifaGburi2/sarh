<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Dollars paid to a factory, for any number of trucks. Written only by the actions in
 * App\Shipments\Pay; a wrong one is voided and stays.
 *
 * @property PaymentMethod $method
 * @property numeric-string $amount
 * @property Carbon $paid_on
 * @property Carbon|null $voided_at
 */
#[Fillable(['site_id', 'amount', 'method', 'reference', 'note', 'paid_on', 'created_by', 'voided_at', 'voided_by', 'void_reason'])]
class FactoryPayment extends Model
{
    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'method' => PaymentMethod::class, 'paid_on' => 'date', 'voided_at' => 'datetime'];
    }

    /** @return BelongsTo<Site, $this> */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @param Builder<FactoryPayment> $query those that were not voided */
    public function scopeCounted(Builder $query): void
    {
        $query->whereNull('voided_at');
    }

    public function isVoid(): bool
    {
        return $this->voided_at !== null;
    }
}
