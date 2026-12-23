<?php

namespace App\Models;

use App\Enums\ReadingStatus;
use App\Enums\ShipmentPaperKind;
use App\Enums\Source;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * One photo of a paper of a trip, and what was read from it. A newer photo is a new row; the
 * old ones stay as they came.
 *
 * @property ShipmentPaperKind $kind
 * @property ReadingStatus $status
 * @property Source $source
 * @property array<string, string>|null $values
 * @property array<string, string>|null $problems
 * @property Carbon $created_at
 */
#[Fillable(['shipment_id', 'kind', 'status', 'reason', 'values', 'problems', 'model', 'input_tokens', 'output_tokens', 'source', 'created_by'])]
#[Hidden(['values'])]
class ShipmentPaper extends Model implements HasMedia
{
    use InteractsWithMedia;

    public const DISK = 'local';

    public const NOT_THIS_PAPER = 'not_this_paper';

    private const PHOTO = 'photo';

    /** Longer than two tries take: the worker is gone. */
    public const STUCK_AFTER_MINUTES = 5;

    protected $attributes = ['status' => 'queued'];

    protected function casts(): array
    {
        return [
            'kind' => ShipmentPaperKind::class,
            'status' => ReadingStatus::class,
            'source' => Source::class,
            'values' => 'encrypted:array',
            'problems' => 'array',
        ];
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::PHOTO)->useDisk(self::DISK)->singleFile();
    }

    /** @return BelongsTo<Shipment, $this> */
    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class);
    }

    public function photo(): ?Media
    {
        return $this->getFirstMedia(self::PHOTO);
    }

    public function keepPhoto(string $path): void
    {
        $this->addMedia($path)->usingName($this->kind->value)
            ->usingFileName($this->kind->value.'.'.pathinfo($path, PATHINFO_EXTENSION))
            ->toMediaCollection(self::PHOTO);
    }

    public function isBeingRead(): bool
    {
        return $this->status === ReadingStatus::Queued && $this->created_at->gt(now()->subMinutes(self::STUCK_AFTER_MINUTES));
    }

    public function showsSomethingElse(): bool
    {
        return $this->reason === self::NOT_THIS_PAPER;
    }

    /** @return array<string, string> what was read, without the rows nobody could read for sure */
    public function sureValues(): array
    {
        return $this->status === ReadingStatus::Check ? array_diff_key($this->values ?? [], $this->problems ?? []) : [];
    }
}
