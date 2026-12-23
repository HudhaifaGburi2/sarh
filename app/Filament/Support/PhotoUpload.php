<?php

namespace App\Filament\Support;

use App\Models\Media;
use App\Support\Images\ImageRenditions;
use Filament\Forms\Components\Select;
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
            ->disk(config('media-library.disk_name'))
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
            ->disk(config('media-library.disk_name'))
            ->visibility('public')
            ->acceptedFileTypes(['application/pdf'])
            ->maxSize(ImageRenditions::MAX_UPLOAD_KB)
            ->downloadable()
            ->openable()
            ->helperText(__('admin.hints.pdf'));
    }

    /**
     * The language of a collection's document, kept on the file (custom property
     * "language") and shown on its download card. Place it after the upload, which saves first.
     */
    public static function documentLanguage(string $collection): Select
    {
        return Select::make($collection.'_language')
            ->label(__('admin.fields.document_language'))
            ->options([
                'ar' => __('catalogue.grade.document_language.ar'),
                'en' => __('catalogue.grade.document_language.en'),
                'ar_en' => __('catalogue.grade.document_language.ar_en'),
            ])
            ->placeholder(__('admin.fields.document_language_unset'))
            ->dehydrated(false)
            ->afterStateHydrated(function (Select $component, ?Model $record) use ($collection): void {
                $media = $record instanceof HasMedia ? $record->getFirstMedia($collection) : null;
                $component->state($media?->getCustomProperty('language'));
            })
            ->saveRelationshipsUsing(function (?Model $record, ?string $state) use ($collection): void {
                $media = $record instanceof HasMedia ? $record->getFirstMedia($collection) : null;

                if ($media === null) {
                    return;
                }

                $state === null ? $media->forgetCustomProperty('language') : $media->setCustomProperty('language', $state);
                $media->save();
            });
    }
}
