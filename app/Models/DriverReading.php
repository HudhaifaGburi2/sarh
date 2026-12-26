<?php

namespace App\Models;

use App\Enums\DriverDocument;
use App\Enums\ReadingStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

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

    public const NOT_THIS_PAPER = 'not_this_paper';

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

    /** Not read, and a better photo would not help: no reader, no credit, a provider that is down, a lost worker. */
    public function needsStaff(): bool
    {
        return $this->isStuck() || ($this->status === ReadingStatus::Failed && $this->reason !== self::NOT_THIS_PAPER
            // What the reader says when it looked and could make nothing of it (reader/sarh_reader/providers.py).
            && ! Str::startsWith((string) $this->reason, ['no usable answer', 'answer does not fit']));
    }

    /** Why it was not read, as a key of logistics.reading.why. Staff can act on most of them. */
    public function why(): string
    {
        $reason = (string) $this->reason;

        return match (true) {
            $this->isStuck(), $reason === 'job failed' => 'stopped',
            $reason === self::NOT_THIS_PAPER => 'not_this_paper',
            $reason === 'not set up' => 'not_set_up',
            $reason === 'limit reached' => 'limit',
            Str::startsWith($reason, 'key refused') => 'key',
            Str::startsWith($reason, 'no credit') => 'credit',
            $this->needsStaff() => 'provider',
            default => 'unclear',
        };
    }

    /** @return BelongsTo<Driver, $this> */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }
}
