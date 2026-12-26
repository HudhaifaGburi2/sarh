<?php

namespace App\Models;

use App\Enums\BlockType;
use App\Models\Concerns\ClearsResponseCache;
use App\Models\Concerns\HasResponsiveImages;
use App\Models\Concerns\HasTranslationStatus;
use App\Models\Concerns\LogsChanges;
use App\Models\Contracts\HasShareImage;
use App\Models\Contracts\ReportsTranslationStatus;
use App\Support\Images\ImageRenditions;
use App\Support\Locales;
use Database\Factories\PageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Arr;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media as SpatieMedia;
use Spatie\Translatable\HasTranslations;

/**
 * A page of the site map, built from blocks (App\Enums\BlockType). The photos its blocks
 * use are in the gallery collection; the home hero's film is in film.
 *
 * @property string $slug
 * @property bool $is_published
 * @property Collection<int, PageBlock> $blocks
 */
#[Fillable(['slug', 'title', 'summary', 'seo_title', 'seo_description', 'is_published', 'sort'])]
class Page extends Model implements HasMedia, HasShareImage, ReportsTranslationStatus
{
    /** @use HasFactory<PageFactory> */
    use ClearsResponseCache, HasFactory, HasResponsiveImages, HasTranslations, HasTranslationStatus, InteractsWithMedia, LogsChanges, SoftDeletes;

    /** Every page and its route name: the site map (docs/website-build-prompt-and-vision.md, A4). */
    public const ROUTES = [
        'home' => 'home',
        // The cards come from the catalogue (CatalogueController); this holds the words above them and the blocks below.
        'products' => 'products.index',
        'about' => 'about',
        'quality' => 'quality',
        'logistics' => 'logistics',
        'markets' => 'markets',
        'contact' => 'contact',
        'privacy' => 'legal.privacy',
        'terms' => 'legal.terms',
    ];

    /** Accepted hero films: short, muted loops. */
    public const FILM_TYPES = ['video/mp4', 'video/webm'];

    /** @var list<string> */
    public array $translatable = ['title', 'summary', 'seo_title', 'seo_description'];

    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
            'sort' => 'integer',
        ];
    }

    public function requiredTranslations(): array
    {
        return ['title'];
    }

    /**
     * Complete in a locale when the title and every text of every visible block are there.
     *
     * @return array<string, bool>
     */
    public function translationStatus(): array
    {
        $status = [];

        foreach (Locales::codes() as $locale) {
            $status[$locale] = filled($this->getTranslation('title', $locale, false))
                && $this->blocks->where('is_visible', true)->every(fn (PageBlock $block): bool => $block->isTranslatedInto($locale));
        }

        return $status;
    }

    /** @return HasMany<PageBlock, $this> */
    public function blocks(): HasMany
    {
        // chaperone(): each loaded block knows its page without another query.
        return $this->hasMany(PageBlock::class)->chaperone()->orderBy('sort')->orderBy('id');
    }

    /** @param  Builder<self>  $query */
    public function scopePublished(Builder $query): void
    {
        $query->where('is_published', true);
    }

    public function routeName(): string
    {
        return self::ROUTES[$this->slug] ?? 'home';
    }

    /** The page in the current locale. */
    public function url(): string
    {
        return route($this->routeName());
    }

    /** The page in a given locale, for links made outside the public site (admin). */
    public function publicUrl(string $locale): string
    {
        $path = (string) parse_url(route($this->routeName()), PHP_URL_PATH);
        $path = preg_replace('#^/(?:'.implode('|', Locales::codes()).')(?=/|$)#', '', $path);

        return url($locale.$path);
    }

    /** The hero photo, else the first photo: for link previews. */
    public function shareImage(): ?Media
    {
        $hero = $this->blocks->firstWhere('type', BlockType::Hero);
        $id = $hero ? Arr::get($hero->data ?? [], 'image') : null;
        $media = ($id ? $this->getMedia('gallery')->firstWhere('id', (int) $id) : null) ?? $this->getFirstMedia('gallery');

        return $media instanceof Media ? $media : null;
    }

    public function film(): ?Media
    {
        $media = $this->getFirstMedia('film');

        return $media instanceof Media ? $media : null;
    }

    public function registerMediaConversions(?SpatieMedia $media = null): void
    {
        $this->registerImageRenditions($media);
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('gallery')->acceptsMimeTypes(ImageRenditions::ACCEPTED_TYPES);
        $this->addMediaCollection('film')->singleFile()->acceptsMimeTypes(self::FILM_TYPES);
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }
}
