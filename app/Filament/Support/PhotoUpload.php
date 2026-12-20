<?php

namespace App\Filament\Support;

use App\Models\Media;
use App\Support\Images\ImageRenditions;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Illuminate\Database\Eloquent\Model;
use Spatie\MediaLibrary\HasMedia;

/**
 * A single photo for a media collection (hero): JPG, PNG, WebP or HEIC up to 25 MB.
 * Warns when the stored photo is narrower than the recommended 2000 px.
 */
final class PhotoUpload
{
    public static function make(string $collection): SpatieMediaLibraryFileUpload
    {
        return SpatieMediaLibraryFileUpload::make($collection)
            ->collection($collection)
            ->visibility('public')
            // No image(): Laravel's image rule rejects HEIC. The MIME types are checked instead.
            ->acceptedFileTypes(ImageRenditions::ACCEPTED_TYPES)
            ->maxSize(ImageRenditions::MAX_UPLOAD_KB)
            ->conversion('card-jpg')
            ->helperText(function (?Model $record) use ($collection): string {
                $media = $record instanceof HasMedia ? $record->getFirstMedia($collection) : null;
                $warning = $media instanceof Media && $media->isLowResolution()
                    ? __('admin.gallery.low_resolution').': '.__('admin.gallery.low_resolution_hint').' '
                    : '';

                return $warning.__('admin.hints.photo');
            });
    }

    /** A single PDF document (spec sheet, safety data sheet). */
    public static function pdf(string $collection): SpatieMediaLibraryFileUpload
    {
        return SpatieMediaLibraryFileUpload::make($collection)
            ->collection($collection)
            ->visibility('public')
            ->acceptedFileTypes(['application/pdf'])
            ->maxSize(ImageRenditions::MAX_UPLOAD_KB)
            ->downloadable()
            ->openable()
            ->helperText(__('admin.hints.pdf'));
    }
}
