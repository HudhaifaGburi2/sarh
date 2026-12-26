<?php

namespace App\Filament\Resources\PermitLists\Pages;

use App\Filament\Resources\PermitLists\PermitListResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditPermitList extends EditRecord
{
    protected static string $resource = PermitListResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }

    protected function getRedirectUrl(): string
    {
        return PermitListResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
