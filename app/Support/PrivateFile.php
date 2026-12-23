<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** A file from the private disk, for someone who was just asked who they are: never kept in a cache, never indexed. */
final class PrivateFile
{
    public static function show(Media $file, ?string $name = null): StreamedResponse
    {
        return Storage::disk($file->disk)->response($file->getPathRelativeToRoot(), $name ?? $file->file_name, [
            'Cache-Control' => 'no-store, private', 'X-Robots-Tag' => 'noindex',
        ]);
    }
}
