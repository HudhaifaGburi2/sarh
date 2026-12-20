<?php

namespace App\Models;

use App\Models\Concerns\HasResponsiveImages;
use App\Models\Concerns\HasTranslationStatus;
use App\Models\Concerns\LogsChanges;
use App\Models\Contracts\HasShareImage;
use App\Models\Contracts\ReportsTranslationStatus;
use App\Support\Images\ImageRenditions;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media as SpatieMedia;
use Spatie\Translatable\HasTranslations;

/**
 * A grade, such as Bitumen 60/70. grade_code and standard are Latin codes shown left
 * to right. key_specs holds up to three spec_definition ids shown on product cards.
 */
#[Fillable([
    'category_id', 'slug', 'name', 'grade_code', 'standard', 'summary', 'description', 'origin',
    'loading_ports', 'min_order_mt', 'packing_options', 'key_specs', 'is_featured', 'is_published',
    'sort', 'seo_title', 'seo_description',
])]
class Product extends Model implements HasMedia, HasShareImage, ReportsTranslationStatus
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory, HasResponsiveImages, HasTranslations, HasTranslationStatus, InteractsWithMedia, LogsChanges, SoftDeletes;

    /** @var list<string> */
    public array $translatable = ['name', 'summary', 'description', 'origin', 'loading_ports', 'seo_title', 'seo_description'];

    protected function casts(): array
    {
        return [
            'min_order_mt' => 'decimal:2',
            'packing_options' => 'array',
            'key_specs' => 'array',
            'is_featured' => 'boolean',
            'is_published' => 'boolean',
            'sort' => 'integer',
        ];
    }

    public function requiredTranslations(): array
    {
        return ['name', 'summary'];
    }

    /** The photo for link previews: the hero, else the first gallery photo, else the category's hero. */
    public function shareImage(): ?Media
    {
        $media = $this->getFirstMedia('hero') ?? $this->getFirstMedia('gallery')
            ?? $this->loadMissing('category')->category?->shareImage();

        return $media instanceof Media ? $media : null;
    }

    /** @return BelongsTo<ProductCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'category_id');
    }

    /**
     * Spec rows with their definitions (a value is never shown without its label and unit).
     *
     * @return HasMany<ProductSpec, $this>
     */
    public function specs(): HasMany
    {
        return $this->hasMany(ProductSpec::class)->with('definition')->orderBy('sort')->orderBy('id');
    }

    /**
     * Spec rows for the cards, in the order chosen in key_specs.
     *
     * @return Collection<int, ProductSpec>
     */
    public function keySpecs(): Collection
    {
        $ids = array_map('intval', $this->key_specs ?? []);

        return $this->specs
            ->filter(fn (ProductSpec $spec): bool => in_array($spec->spec_definition_id, $ids, true))
            ->sortBy(fn (ProductSpec $spec): int => (int) array_search($spec->spec_definition_id, $ids, true))
            ->values();
    }

    /** @return Collection<int, PackingType> */
    public function packingTypes(): Collection
    {
        $keys = $this->packing_options ?? [];

        return PackingType::query()->whereIn('key', $keys)->ordered()->get();
    }

    /** @param  Builder<self>  $query */
    public function scopePublished(Builder $query): void
    {
        $query->where('is_published', true)
            ->whereHas('category', fn (Builder $category) => $category->where('is_published', true));
    }

    /** @param  Builder<self>  $query */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort')->orderBy('id');
    }

    public function registerMediaConversions(?SpatieMedia $media = null): void
    {
        $this->registerImageRenditions($media);
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('gallery')->acceptsMimeTypes(ImageRenditions::ACCEPTED_TYPES);
        $this->addMediaCollection('hero')->singleFile()->acceptsMimeTypes(ImageRenditions::ACCEPTED_TYPES);
        $this->addMediaCollection('spec_sheet')->singleFile()->acceptsMimeTypes(['application/pdf']);
        $this->addMediaCollection('msds')->singleFile()->acceptsMimeTypes(['application/pdf']);
    }
}
