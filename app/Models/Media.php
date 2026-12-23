<?php

namespace App\Models;

use App\Enums\ShotType;
use App\Models\Concerns\ClearsResponseCache;
use App\Support\Images\ImageRenditions;
use App\Support\Images\ResponsiveImage;
use App\Support\Locales;
use App\Support\LocalizedText;
use Spatie\MediaLibrary\MediaCollections\Models\Media as BaseMedia;

/**
 * A stored file. Photos carry custom properties set on upload and in the admin:
 * width, height, placeholder (tiny base64 WebP), caption and alt ({ar, en}),
 * shot_type and focal (x and y in percent).
 */
class Media extends BaseMedia
{
    use ClearsResponseCache;

    /** Papers of drivers, trips and customs are private: every upload would empty the site's cache. */
    protected function isOnPublicPages(): bool
    {
        return ! in_array($this->model_type, array_map(fn (string $model): string => (new $model)->getMorphClass(), [Driver::class, ShipmentPaper::class, CustomsPaper::class]), true);
    }

    public function caption(?string $locale = null): ?string
    {
        return $this->translatedProperty('caption', $locale);
    }

    /** Alt text in the locale, falling back to the caption. Empty means decorative. */
    public function alt(?string $locale = null): string
    {
        return $this->translatedProperty('alt', $locale) ?? $this->caption($locale) ?? '';
    }

    /** Alt text written in every language (the admin asks for it on upload and edit). */
    public function hasAlt(): bool
    {
        return collect(Locales::codes())->every(fn (string $locale): bool => $this->translatedProperty('alt', $locale) !== null);
    }

    public function shotType(): ?ShotType
    {
        return ShotType::tryFrom((string) $this->getCustomProperty('shot_type'));
    }

    public function width(): ?int
    {
        $width = $this->getCustomProperty('width');

        return is_numeric($width) ? (int) $width : null;
    }

    public function height(): ?int
    {
        $height = $this->getCustomProperty('height');

        return is_numeric($height) ? (int) $height : null;
    }

    public function isLowResolution(): bool
    {
        return $this->width() !== null && $this->width() < ImageRenditions::RECOMMENDED_WIDTH;
    }

    /** @return array{0: int, 1: int} focal point in percent, centre by default */
    public function focal(): array
    {
        $focal = (array) $this->getCustomProperty('focal', []);

        return [
            (int) max(0, min(100, (int) ($focal['x'] ?? 50))),
            (int) max(0, min(100, (int) ($focal['y'] ?? 50))),
        ];
    }

    /** @return array{0: ?int, 1: ?int} focal point in pixels of the original, or nulls */
    public function focalPixel(): array
    {
        if ($this->width() === null || $this->height() === null) {
            return [null, null];
        }

        [$x, $y] = $this->focal();

        return [(int) round($this->width() * $x / 100), (int) round($this->height() * $y / 100)];
    }

    /** CSS object-position for the focal point. */
    public function objectPosition(): string
    {
        [$x, $y] = $this->focal();

        return "{$x}% {$y}%";
    }

    /**
     * The largest WebP rendition with its real size, for the full-screen lightbox. Until
     * the renditions exist (they are queued), the original.
     *
     * @return array{src: string, width: int, height: int}
     */
    public function lightboxImage(): array
    {
        $width = $this->width() ?? 1600;
        $height = $this->height() ?? 1200;

        foreach (['xl', 'large', 'card'] as $size) {
            $name = ImageRenditions::name($size, 'webp');

            if ($this->hasGeneratedConversion($name)) {
                $scaled = min(ImageRenditions::WIDTHS[$size], $width);

                return ['src' => $this->getUrl($name), 'width' => $scaled, 'height' => (int) round($height * $scaled / max(1, $width))];
            }
        }

        return ['src' => $this->getUrl(), 'width' => $width, 'height' => $height];
    }

    public function thumbnailUrl(): string
    {
        return $this->getAvailableUrl([ImageRenditions::name('thumb', 'webp'), ImageRenditions::name('thumb', 'jpg')]);
    }

    public function responsiveImage(): ResponsiveImage
    {
        return ResponsiveImage::fromMedia($this);
    }

    /**
     * Caption or alt text for the page's locale, falling back to the Arabic source
     * (marked, so the element gets lang and dir). Alt falls back to the caption.
     */
    public function localized(string $property, ?string $locale = null): LocalizedText
    {
        $locale ??= app()->getLocale();

        foreach (array_unique([$locale, Locales::SOURCE]) as $candidate) {
            $text = $property === 'alt' ? $this->alt($candidate) : $this->translatedProperty($property, $candidate);

            if (filled($text)) {
                return new LocalizedText((string) $text, $candidate, $candidate !== $locale);
            }
        }

        return new LocalizedText('', $locale);
    }

    private function translatedProperty(string $name, ?string $locale): ?string
    {
        $values = (array) $this->getCustomProperty($name, []);
        $locale ??= app()->getLocale();

        return filled($values[$locale] ?? null) ? (string) $values[$locale] : null;
    }
}
