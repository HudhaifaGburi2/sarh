<?php

namespace App\Models;

use App\Catalogue\Choice;
use App\Enums\ProductColor;
use App\Enums\ProductFamily;
use App\Models\Concerns\ClearsResponseCache;
use App\Models\Concerns\FlushesCatalogueMenu;
use App\Models\Concerns\HasResponsiveImages;
use App\Models\Concerns\HasTranslationStatus;
use App\Models\Concerns\KeptWhileUsed;
use App\Models\Concerns\LogsChanges;
use App\Models\Contracts\HasShareImage;
use App\Models\Contracts\ReportsTranslationStatus;
use App\Support\Images\ImageRenditions;
use Database\Factories\ProductCategoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media as SpatieMedia;
use Spatie\Translatable\HasTranslations;

/**
 * A product family (bitumen, sulfur, petroleum products). Sets the colour theme of
 * its pages through product_color.
 *
 * @property ProductColor $product_color
 * @property ProductFamily|null $family which of the bot's three products it holds (ADR 0024)
 * @property list<array{name_ar?: string, name_en?: string, note?: string|null, product_id?: int|string|null}>|null $choices what a client picks on its card (ADR 0025)
 * @property list<string>|null $packing_options packing_types.key values; empty offers what suits its grades or its family
 */
#[Fillable(['slug', 'name', 'tagline', 'description', 'product_color', 'family', 'choices', 'packing_options', 'inspection', 'sort', 'is_published', 'seo_title', 'seo_description'])]
class ProductCategory extends Model implements HasMedia, HasShareImage, ReportsTranslationStatus
{
    /** @use HasFactory<ProductCategoryFactory> */
    use ClearsResponseCache, FlushesCatalogueMenu, HasFactory, HasResponsiveImages, HasTranslations, HasTranslationStatus, InteractsWithMedia, KeptWhileUsed, LogsChanges, SoftDeletes;

    /** More are on the page of the grade. */
    public const CARD_PHOTOS = 8;

    /** @var list<string> */
    public array $translatable = ['name', 'tagline', 'description', 'inspection', 'seo_title', 'seo_description'];

    protected function casts(): array
    {
        return [
            'product_color' => ProductColor::class,
            'family' => ProductFamily::class,
            'choices' => 'array',
            'packing_options' => 'array',
            'is_published' => 'boolean',
            'sort' => 'integer',
        ];
    }

    public function requiredTranslations(): array
    {
        return ['name', 'tagline'];
    }

    public function shareImage(): ?Media
    {
        $media = $this->getFirstMedia('hero');

        return $media instanceof Media ? $media : null;
    }

    /**
     * The pictures a client swipes through on its card: its own, then those of the grade on the card. The same file in two
     * places is shown once.
     *
     * @return Collection<int, Media>
     */
    public function cardPhotos(): Collection
    {
        $own = collect([$this->shareImage(), ...$this->getMedia('gallery')])->filter(fn (mixed $photo): bool => $photo instanceof Media);
        // By name: the server makes an upload smaller in its own time, so sizes differ for a while.
        $ofGrade = $this->cardGrade()?->photos()->whereNotIn('file_name', $own->pluck('file_name'));

        return $own->concat($ofGrade ?? [])->take(self::CARD_PHOTOS)->values();
    }

    /** The category's page in a given locale, for links made outside the public site (admin). */
    public function publicUrl(string $locale): string
    {
        return url($locale.'/products/'.$this->slug);
    }

    /** The category's page in the current locale. */
    public function url(): string
    {
        return route('products.category', ['category' => $this->slug]);
    }

    /** The data-product theme (tokens.css) for this category's colour. */
    public function theme(): string
    {
        return $this->product_color->value;
    }

    /**
     * What a client chooses on its card: the choices staff wrote, else its published grades. Load the products with it.
     *
     * @return Collection<string, Choice>
     */
    public function cardChoices(?string $locale = null): Collection
    {
        $locale ??= app()->getLocale();
        $grades = $this->publishedGrades();

        return collect($this->choices ?: [])
            ->map(fn (array $row): Choice => Choice::fromRow($row, $grades->firstWhere('id', (int) ($row['product_id'] ?? 0)), $locale))
            ->filter(fn (Choice $choice): bool => ! $choice->name->isEmpty())
            ->whenEmpty(fn () => $grades->map(fn (Product $grade): Choice => Choice::ofGrade($grade, $locale)))
            ->keyBy('key');
    }

    /** The grade whose main specs its card shows: the one its choices belong to, if they name one. */
    public function cardGrade(): ?Product
    {
        $grades = $this->publishedGrades();
        $chosen = collect($this->choices ?: [])->pluck('product_id')->map(fn ($id): int => (int) $id);

        return $grades->first(fn (Product $grade): bool => $chosen->contains($grade->id))
            ?? $grades->firstWhere('is_featured', true) ?? $grades->first();
    }

    /** @return Collection<int, PackingType> */
    public function packingTypes(): Collection
    {
        $keys = $this->packing_options ?: $this->publishedGrades()->flatMap(fn (Product $grade): array => $grade->packing_options ?? [])->all();

        return PackingType::byKey()->filter(fn (PackingType $type): bool => $keys === []
            ? $this->family === null || $this->family->comesIn($type->key)
            : in_array($type->key, $keys, true))->values()->toBase();
    }

    /** @return Collection<int, Product> */
    private function publishedGrades(): Collection
    {
        return $this->products->where('is_published', true)->sortBy([['sort', 'asc'], ['id', 'asc']])->values()->toBase();
    }

    /** @param  Builder<self>  $query with all that a card shows */
    public function scopeForCards(Builder $query): void
    {
        $query->with(['media', 'products' => fn ($products) => $products->where('is_published', true)->with(['specs', 'media'])]);
    }

    /** @return HasMany<Product, $this> */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'category_id');
    }

    /** @param  Builder<self>  $query on the site: published, and not of a product that is not sold */
    public function scopePublished(Builder $query): void
    {
        $query->where('is_published', true)
            ->where(fn (Builder $category) => $category->whereNull('family')->orWhereIn('family', ProductFamily::sold()));
    }

    /** What scopePublished() asks, for one that is loaded. */
    public function isOnSite(): bool
    {
        return $this->is_published && ($this->family === null || $this->family->isSold());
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
        $this->addMediaCollection('hero')->singleFile()->acceptsMimeTypes(ImageRenditions::ACCEPTED_TYPES);
        $this->addMediaCollection('gallery')->acceptsMimeTypes(ImageRenditions::ACCEPTED_TYPES);
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /** Its products have nowhere to be without it, also those in the bin. */
    public function isUsed(): bool
    {
        return Product::withTrashed()->where('category_id', $this->id)->exists();
    }
}
