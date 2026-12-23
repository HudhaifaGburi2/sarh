<?php

namespace App\Filament\Resources\Loads\Pages;

use App\Filament\Resources\Loads\LoadResource;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditLoad extends EditRecord
{
    protected static string $resource = LoadResource::class;

    protected function getHeaderActions(): array
    {
        return [ViewAction::make()];
    }

    protected function getRedirectUrl(): string
    {
        return LoadResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
