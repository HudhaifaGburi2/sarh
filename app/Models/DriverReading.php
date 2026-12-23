<?php

namespace App\Models;

use App\Enums\DriverDocument;
use App\Enums\ReadingStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One paper read from a photo (ADR 0010). It holds the values, encrypted, only until the
 * driver confirms them; then the names of the rows they corrected stay for the reviewer.
 *
 * @property DriverDocument $document
 * @property ReadingStatus $status
 * @property array<string, string>|null $values
 * @property array<string, string>|null $problems
 * @property list<string>|null $corrected
 * @property Carbon|null $confirmed_at
 */
#[Fillable(['document', 'media_id', 'status', 'reason', 'model', 'values', 'problems', 'corrected', 'input_tokens', 'output_tokens', 'confirmed_at'])]
#[Hidden(['values'])]
class DriverReading extends Model
{
    /** Longer than two tries take: the worker is gone, and the driver should not wait on. */
    private const STUCK_AFTER_MINUTES = 5;

    protected $attributes = ['status' => 'queued'];

    protected function casts(): array
    {
        return [
            'document' => DriverDocument::class,
            'status' => ReadingStatus::class,
            'values' => 'encrypted:array',
            'problems' => 'array',
            'corrected' => 'array',
            'confirmed_at' => 'datetime',
        ];
    }

    public function isStuck(): bool
    {
        return $this->status === ReadingStatus::Queued && $this->created_at?->lt(now()->subMinutes(self::STUCK_AFTER_MINUTES));
    }

    /** @return BelongsTo<Driver, $this> */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }
}
