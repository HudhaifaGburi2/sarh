<?php

namespace App\Filament\Resources\SheetImports\Pages;

use App\Filament\Resources\SheetImports\SheetImportResource;
use App\Models\SheetImport;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** @property SheetImport $record */
class ViewSheetImport extends ViewRecord
{
    protected static string $resource = SheetImportResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('original')->label(__('certificates.actions.original'))->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
                ->action(fn (SheetImport $record): StreamedResponse => Storage::disk(SheetImport::DISK)->download($record->path, $record->file_name)),
        ];
    }
}
