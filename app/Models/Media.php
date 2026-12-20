<?php

namespace App\Models;

use App\Enums\ShotType;
use App\Support\Images\ImageRenditions;
use App\Support\Images\ResponsiveImage;
use Spatie\MediaLibrary\MediaCollections\Models\Media as BaseMedia;

/**
 * A stored file. Photos carry custom properties set on upload and in the admin:
 * width, height, placeholder (tiny base64 WebP), caption and alt ({ar, en}),
 * shot_type and focal (x and y in percent).
 */
class Media extends BaseMedia
{
    public function caption(?string $locale = null): ?string
    {
        return $this->translatedProperty('caption', $locale);
    }

    /** Alt text in the locale, falling back to the caption. Empty means decorative. */
    public function alt(?string $locale = null): string
    {
        return $this->translatedProperty('alt', $locale) ?? $this->caption($locale) ?? '';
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

    public function responsiveImage(): ResponsiveImage
    {
        return ResponsiveImage::fromMedia($this);
    }

    private function translatedProperty(string $name, ?string $locale): ?string
    {
        $values = (array) $this->getCustomProperty($name, []);
        $locale ??= app()->getLocale();

        return filled($values[$locale] ?? null) ? (string) $values[$locale] : null;
    }
}
