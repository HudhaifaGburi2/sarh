<?php

namespace App\Listeners;

use App\Support\Images\ImageRenditions;
use App\Support\Images\ImageSanitizer;
use Illuminate\Support\Facades\Log;
use Spatie\MediaLibrary\MediaCollections\Events\MediaHasBeenAddedEvent;

/**
 * Runs when a file has been stored and before its renditions are made: cleans the
 * photo (orientation, no location data, JPEG for HEIC) and records its size and
 * blur placeholder on the media record.
 */
class PrepareUploadedImage
{
    public function __construct(private readonly ImageSanitizer $sanitizer) {}

    public function handle(MediaHasBeenAddedEvent $event): void
    {
        $media = $event->media;

        if (! in_array($media->collection_name, ImageRenditions::COLLECTIONS, true)
            || ! str_starts_with((string) $media->mime_type, 'image/')) {
            return;
        }

        $path = $media->getPath();

        if (! is_file($path)) {
            return;
        }

        if (! ImageSanitizer::available()) {
            Log::warning('Photo kept as uploaded: the imagick extension is missing.', ['media_id' => $media->getKey()]);

            return;
        }

        $image = $this->sanitizer->sanitize($path);

        $media->file_name = basename($image->path);
        $media->mime_type = $image->mime;
        $media->size = (int) filesize($image->path);
        $media->setCustomProperty('width', $image->width);
        $media->setCustomProperty('height', $image->height);
        $media->setCustomProperty('placeholder', $image->placeholder);
        $media->save();
    }
}
