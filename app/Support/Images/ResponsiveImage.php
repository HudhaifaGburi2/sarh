<?php

namespace App\Support\Images;

use App\Models\Media;
use InvalidArgumentException;

/**
 * One image in several widths and formats, ready for <x-image>.
 *
 * Build-time brand images come from the manifest written by `php artisan sarh:images`.
 * Catalogue photos come from spatie/laravel-medialibrary (fromMedia, delivery step 3).
 *
 * @phpstan-type ManifestFile array{path: string, width: int}
 * @phpstan-type ManifestEntry array{width: int, height: int, placeholder?: string, formats: array<string, list<ManifestFile>>}
 */
final class ResponsiveImage
{
    /**
     * @param  array<string, string>  $sources  MIME type => srcset, best format first (AVIF, WebP)
     */
    public function __construct(
        public readonly string $src,
        public readonly int $width,
        public readonly int $height,
        public readonly string $srcset = '',
        public readonly array $sources = [],
        public readonly ?string $placeholder = null,
    ) {}

    /** @var array<string, ManifestEntry>|null */
    private static ?array $manifest = null;

    public static function manifestPath(): string
    {
        return resource_path('images/responsive.json');
    }

    public static function fromManifest(string $name): self
    {
        $entry = self::manifest()[$name] ?? throw new InvalidArgumentException("Responsive image [{$name}] is not in the manifest. Run `php artisan sarh:images`.");

        $srcset = fn (string $format): string => collect($entry['formats'][$format] ?? [])
            ->map(fn (array $file): string => asset($file['path']).' '.$file['width'].'w')
            ->implode(', ');

        $fallback = collect($entry['formats']['jpeg'])->sortBy('width')->last();

        return new self(
            src: asset($fallback['path']),
            width: $entry['width'],
            height: $entry['height'],
            srcset: $srcset('jpeg'),
            sources: array_filter(['image/avif' => $srcset('avif'), 'image/webp' => $srcset('webp')]),
            placeholder: $entry['placeholder'] ?? null,
        );
    }

    /**
     * From a media library photo. Uses the renditions that have been generated; while
     * the queue is still working, falls back to the original. Renditions are never
     * wider than the original, so srcset widths are capped at its width.
     */
    public static function fromMedia(Media $media): self
    {
        $width = $media->width() ?? 0;
        $height = $media->height() ?? 0;

        /** @var array<int, string> $sizes actual width => size name, smallest first */
        $sizes = [];
        foreach (ImageRenditions::WIDTHS as $size => $nominal) {
            $actual = $width > 0 ? min($nominal, $width) : $nominal;
            if (! isset($sizes[$actual]) && $media->hasGeneratedConversion(ImageRenditions::name($size, 'jpg'))) {
                $sizes[$actual] = $size;
            }
        }

        if ($sizes === []) {
            return new self(
                src: $media->getUrl(),
                width: $width ?: 1600,
                height: $height ?: 1000,
                placeholder: $media->getCustomProperty('placeholder'),
            );
        }

        $srcset = fn (string $format): string => collect($sizes)
            ->filter(fn (string $size): bool => $media->hasGeneratedConversion(ImageRenditions::name($size, $format)))
            ->map(fn (string $size, int $actual): string => $media->getUrl(ImageRenditions::name($size, $format)).' '.$actual.'w')
            ->implode(', ');

        // The <img> fallback: the largest rendition below xl, for browsers without srcset.
        $belowXl = array_filter($sizes, fn (string $size): bool => $size !== 'xl');
        $fallback = $belowXl === [] ? reset($sizes) : $belowXl[max(array_keys($belowXl))];

        return new self(
            src: $media->getUrl(ImageRenditions::name($fallback, 'jpg')),
            width: $width ?: ImageRenditions::WIDTHS[$fallback],
            height: $height ?: ImageRenditions::WIDTHS[$fallback],
            srcset: $srcset('jpg'),
            sources: array_filter(['image/avif' => $srcset('avif'), 'image/webp' => $srcset('webp')]),
            placeholder: $media->getCustomProperty('placeholder'),
        );
    }

    public static function exists(string $name): bool
    {
        return array_key_exists($name, self::manifest());
    }

    /** Width divided by height, for aspect-ratio. */
    public function ratio(): string
    {
        return $this->width.' / '.$this->height;
    }

    /** @return array<string, ManifestEntry> */
    private static function manifest(): array
    {
        if (self::$manifest === null) {
            $path = self::manifestPath();
            self::$manifest = is_file($path) ? (array) json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR) : [];
        }

        return self::$manifest;
    }

    public static function flush(): void
    {
        self::$manifest = null;
    }
}
