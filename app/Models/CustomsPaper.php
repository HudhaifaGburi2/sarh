<?php

namespace App\Models;

use App\Enums\CustomsPaperKind;
use App\Enums\Source;
use App\Support\PublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * A paper given to us for customs: for one truck's file, or for every truck of an order.
 *
 * @property string $public_id its code in an address
 * @property CustomsPaperKind $kind
 * @property Source $source
 */
#[Fillable(['customs_clearance_id', 'order_id', 'kind', 'number', 'source', 'created_by'])]
class CustomsPaper extends Model implements HasMedia
{
    use InteractsWithMedia;

    public const DISK = 'local';

    private const FILE = 'file';

    protected static function booted(): void
    {
        self::creating(PublicId::give(...));
    }

    protected function casts(): array
    {
        return ['kind' => CustomsPaperKind::class, 'source' => Source::class];
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::FILE)->useDisk(self::DISK)->singleFile();
    }

    /** @return BelongsTo<CustomsClearance, $this> */
    public function clearance(): BelongsTo
    {
        return $this->belongsTo(CustomsClearance::class, 'customs_clearance_id');
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function file(): ?Media
    {
        return $this->getFirstMedia(self::FILE);
    }

    public function keepFile(string $path): void
    {
        $this->addMedia($path)->usingName($this->kind->value)
            ->usingFileName($this->kind->value.'.'.strtolower(pathinfo($path, PATHINFO_EXTENSION)))
            ->toMediaCollection(self::FILE);
    }
}
