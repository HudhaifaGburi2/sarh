<?php

namespace App\Models;

use App\Enums\SpecGroup;
use App\Models\Concerns\ClearsResponseCache;
use App\Models\Concerns\HasTranslationStatus;
use App\Models\Concerns\KeptWhileUsed;
use App\Models\Concerns\LogsChanges;
use App\Models\Contracts\ReportsTranslationStatus;
use Database\Factories\SpecDefinitionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Translatable\HasTranslations;

/** A property that grades are measured on, such as penetration at 25 °C (ASTM D5). */
#[Fillable(['key', 'label', 'unit', 'test_method', 'group', 'sort'])]
class SpecDefinition extends Model implements ReportsTranslationStatus
{
    /** @use HasFactory<SpecDefinitionFactory> */
    use ClearsResponseCache, HasFactory, HasTranslations, HasTranslationStatus, KeptWhileUsed, LogsChanges;

    /** @var list<string> */
    public array $translatable = ['label'];

    protected function casts(): array
    {
        return [
            'group' => SpecGroup::class,
            'sort' => 'integer',
        ];
    }

    public function requiredTranslations(): array
    {
        return ['label'];
    }

    /** @return HasMany<ProductSpec, $this> */
    public function productSpecs(): HasMany
    {
        return $this->hasMany(ProductSpec::class);
    }

    /** @param  Builder<self>  $query */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort')->orderBy('id');
    }

    /** A product has a value for it. */
    public function isUsed(): bool
    {
        return $this->productSpecs()->exists();
    }
}
