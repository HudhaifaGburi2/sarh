<?php

namespace App\Filament\Resources\Loads\Pages;

use App\Filament\Resources\Loads\LoadResource;
use App\Filament\Support\SavesOnlyChanges;
use App\Loads\RunLoad;
use App\Models\Load;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

/** @property Load $record */
class EditLoad extends EditRecord
{
    use SavesOnlyChanges;

    protected static string $resource = LoadResource::class;

    protected function getHeaderActions(): array
    {
        return [ViewAction::make()];
    }

    protected function afterSave(): void
    {
        app(RunLoad::class)->unschedule($this->record);
    }

    protected function getRedirectUrl(): string
    {
        return LoadResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
