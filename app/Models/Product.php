<?php

namespace App\Models;

use App\Catalogue\Choice;
use App\Models\Concerns\ClearsResponseCache;
use App\Models\Concerns\FlushesCatalogueMenu;
use App\Models\Concerns\HasResponsiveImages;
use App\Models\Concerns\HasTranslationStatus;
use App\Models\Concerns\KeptWhileUsed;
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
 *
 * @property list<string>|null $packing_options packing_types.key values
 * @property list<int>|null $key_specs
 * @property string|null $density_min kilograms in a litre as loaded, to check a loading certificate
 * @property string|null $density_max
 */
#[Fillable([
    'category_id', 'slug', 'name', 'grade_code', 'standard', 'summary', 'description', 'origin',
    'loading_ports', 'min_order_mt', 'packing_options', 'key_specs', 'is_featured', 'is_published',
    'sort', 'seo_title', 'seo_description', 'density_min', 'density_max', 'hs_code',
])]
class Product extends Model implements HasMedia, HasShareImage, ReportsTranslationStatus
{
    /** @use HasFactory<ProductFactory> */
    use ClearsResponseCache, FlushesCatalogueMenu, HasFactory, HasResponsiveImages, HasTranslations, HasTranslationStatus, InteractsWithMedia, KeptWhileUsed, LogsChanges, SoftDeletes;

    /** @var list<string> */
    public array $translatable = ['name', 'summary', 'description', 'origin', 'loading_ports', 'seo_title', 'seo_description'];

    protected function casts(): array
    {
        return [
            'min_order_mt' => 'decimal:2',
            'density_min' => 'decimal:3',
            'density_max' => 'decimal:3',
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

    /** @return Collection<int, PackingType> in the admin's packing order */
    public function packingTypes(): Collection
    {
        $keys = $this->packing_options ?? [];

        // Not only(): on an Eloquent collection it matches primary keys, not the "key" column.
        return PackingType::byKey()->filter(fn (PackingType $type): bool => in_array($type->key, $keys, true))->values();
    }

    /** The grade's page in a given locale, for links made outside the public site (admin). */
    public function publicUrl(string $locale): string
    {
        return url($locale.'/products/'.$this->category->slug.'/'.$this->slug);
    }

    /** The grade's page in the current locale. Load the category with the grade. */
    public function url(): string
    {
        return route('products.grade', ['category' => $this->category->slug, 'grade' => $this->slug]);
    }

    /**
     * Where "Request quotation" goes, carrying the photo the visitor was looking at.
     * Step 5 opens the quote sheet from these parameters.
     */
    public function quoteUrl(?Media $photo = null): string
    {
        return route('quote.create', array_filter(['product' => $this->getKey(), 'photo' => $photo?->getKey()]));
    }

    /**
     * The key specs as short lines ("Penetration at 25 °C 60–70 0.1 mm"), for WhatsApp
     * messages, share cards and the request snapshot.
     *
     * @return list<string>
     */
    public function keySpecLines(?string $locale = null): array
    {
        $locale ??= app()->getLocale();

        // Plain text for captions, WhatsApp, email and link previews, where no markup can keep
        // a value left to right: it is isolated with U+2066 … U+2069 instead, or Arabic text
        // around it turns "60–70" into "70–60". Spaces inside a value or before a unit are
        // non-breaking, and a word joiner (U+2060) after a range dash keeps "49–56" on one line.
        return $this->keySpecs()
            ->map(fn (ProductSpec $spec): string => trim($spec->definition->localized('label', $locale)->keepUnits()->text.' '
                .($spec->hasText()
                    ? $spec->localized('value_text', $locale)->text
                    : "\u{2066}".str_replace([' ', '–'], ["\u{00A0}", "–\u{2060}"], $spec->displayWithUnit($locale))."\u{2069}")))
            ->values()->all();
    }

    /**
     * The names of this grade in its markets, each with its standard, as staff wrote them on the card of its category
     * (ADR 0024 and 0025). Empty when the card has none for it. What a client may ask for, never a promise.
     *
     * @return \Illuminate\Support\Collection<string, Choice>
     */
    public function marketNames(?string $locale = null): \Illuminate\Support\Collection
    {
        return collect($this->category->choices ?: [])
            ->filter(fn (array $row): bool => (int) ($row['product_id'] ?? 0) === $this->id)
            ->map(fn (array $row): Choice => Choice::fromRow($row, $this, $locale ?? app()->getLocale()))
            ->filter(fn (Choice $choice): bool => $choice->note !== null && ! $choice->name->isEmpty())
            ->keyBy('key');
    }

    /** @return list<string> the standards of its names, else its own */
    public function standards(): array
    {
        return $this->marketNames()->pluck('note')->unique()->values()->all() ?: array_filter([$this->standard]);
    }

    /** The photo for cards: the hero, else the first gallery photo. */
    public function cardImage(): ?Media
    {
        $media = $this->getFirstMedia('hero') ?? $this->getFirstMedia('gallery');

        return $media instanceof Media ? $media : null;
    }

    /**
     * Gallery photos in the staff's order.
     *
     * @return \Illuminate\Support\Collection<int, Media>
     */
    public function photos(): \Illuminate\Support\Collection
    {
        /** @var \Illuminate\Support\Collection<int, Media> */
        return $this->getMedia('gallery')->filter(fn ($media): bool => $media instanceof Media)->values()->toBase();
    }

    /** @param  Builder<self>  $query */
    public function scopeForCards(Builder $query): void
    {
        $query->with(['category', 'media', 'specs']);
    }

    /** @param  Builder<self>  $query */
    public function scopePublished(Builder $query): void
    {
        $query->where('is_published', true)
            ->whereHas('category', fn (Builder $category) => $category->published());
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

    /** On an order, a load or a truck, now or in the past. */
    public function isUsed(): bool
    {
        return $this->isForceDeleting()
            && (Order::query()->whereBelongsTo($this)->exists() || Load::query()->whereBelongsTo($this)->exists() || Shipment::query()->whereBelongsTo($this)->exists());
    }
}
