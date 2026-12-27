<?php

namespace App\Support;

use App\Models\Media;
use App\Models\SheetImport;
use App\Settings\SiteSettings;
use App\WhatsApp\GuideVideos;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * What the database says is stored but is not on the disk: photos, drivers' and trips' papers, customs papers, the Excel files
 * of factories, partners' logos and the bot's videos. It names records by kind and number only, never people or file names.
 */
final class MissingFiles
{
    /** @return Collection<int, array{kind: string, id: int|string, missing: bool}> every stored file */
    public static function check(): Collection
    {
        $files = collect();

        Media::query()->select(['id', 'model_type', 'model_id', 'collection_name', 'file_name', 'disk'])->lazyById()
            ->each(fn (Media $file) => $files->push([
                'kind' => class_basename($file->model_type).': '.$file->collection_name,
                'id' => (int) $file->model_id,
                'missing' => ! Storage::disk($file->disk)->exists($file->getPathRelativeToRoot()),
            ]));

        SheetImport::query()->select(['id', 'path'])->lazyById()
            ->each(fn (SheetImport $sheet) => $files->push([
                'kind' => 'SheetImport: file', 'id' => $sheet->id, 'missing' => ! Storage::disk(SheetImport::DISK)->exists($sheet->path),
            ]));

        foreach (app(SiteSettings::class)->partners as $number => $partner) {
            if (filled($partner['logo'] ?? null)) {
                $files->push(['kind' => 'SiteSettings: partner logo', 'id' => $number + 1, 'missing' => ! Storage::disk('public')->exists($partner['logo'])]);
            }
        }

        foreach (GuideVideos::paths() as $language => $path) {
            $files->push(['kind' => 'BotSettings: guide video', 'id' => $language, 'missing' => ! Storage::disk(GuideVideos::DISK)->exists($path)]);
        }

        return $files;
    }
}
