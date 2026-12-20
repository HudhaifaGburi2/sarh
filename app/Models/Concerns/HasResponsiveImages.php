<?php

namespace App\Models\Concerns;

use App\Models\Media;
use App\Support\Images\ImageRenditions;
use Spatie\Image\Enums\Fit;

/**
 * Image renditions for the gallery and hero collections: thumb 400, card 800,
 * large 1600 and xl 2400 in AVIF, WebP and JPEG, plus a 1200×630 JPEG for link
 * previews cropped around the focal point. Never upscaled; generated on the queue.
 * Use together with InteractsWithMedia and call registerImageRenditions() from
 * registerMediaConversions().
 */
trait HasResponsiveImages
{
    /** Call from registerMediaConversions(). */
    protected function registerImageRenditions(?\Spatie\MediaLibrary\MediaCollections\Models\Media $media = null): void
    {
        foreach (ImageRenditions::WIDTHS as $size => $width) {
            foreach (ImageRenditions::FORMATS as $format => $quality) {
                $this->addMediaConversion(ImageRenditions::name($size, $format))
                    ->performOnCollections(...ImageRenditions::COLLECTIONS)
                    ->fit(Fit::Max, $width)
                    ->format($format)
                    ->quality($quality);
            }
        }

        [$x, $y] = $media instanceof Media ? $media->focalPixel() : [null, null];

        $this->addMediaConversion('og')
            ->performOnCollections(...ImageRenditions::COLLECTIONS)
            ->focalCropAndResize(1200, 630, $x, $y)
            ->format('jpg')
            ->quality(82);
    }
}
