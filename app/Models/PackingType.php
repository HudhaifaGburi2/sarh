<?php

namespace App\Models;

use App\Models\Concerns\ClearsResponseCache;
use App\Models\Concerns\HasTranslationStatus;
use App\Models\Concerns\KeptWhileUsed;
use App\Models\Concerns\LogsChanges;
use App\Models\Contracts\ReportsTranslationStatus;
use Database\Factories\PackingTypeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Spatie\Translatable\HasTranslations;

/** A way a grade can be packed and shipped, such as drums of 180 kg. icon is a sprite name. */
#[Fillable(['key', 'name', 'description', 'icon', 'sort'])]
class PackingType extends Model implements ReportsTranslationStatus
{
    /** @use HasFactory<PackingTypeFactory> */
    use ClearsResponseCache, HasFactory, HasTranslations, HasTranslationStatus, KeptWhileUsed, LogsChanges;

    /** @var list<string> */
    public array $translatable = ['name', 'description'];

    protected function casts(): array
    {
        return ['sort' => 'integer'];
    }

    public function requiredTranslations(): array
    {
        return ['name'];
    }

    /** @param  Builder<self>  $query */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort')->orderBy('id');
    }

    /**
     * Every packing type keyed by key, in order. Loaded once per request: grade cards
     * look up their packing options here instead of querying each.
     *
     * @return Collection<string, self>
     */
    public static function byKey(): Collection
    {
        return once(fn (): Collection => self::query()->ordered()->get()->keyBy('key'));
    }

    /** A product or a card offers it. They keep the key. */
    public function isUsed(): bool
    {
        return Product::withTrashed()->whereJsonContains('packing_options', $this->key)->exists()
            || ProductCategory::withTrashed()->whereJsonContains('packing_options', $this->key)->exists();
    }
}
