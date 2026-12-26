<?php

namespace App\Filament\Resources\PermitLists\Pages;

use App\Filament\Resources\PermitLists\PermitListResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListPermitLists extends ListRecords
{
    protected static string $resource = PermitListResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
