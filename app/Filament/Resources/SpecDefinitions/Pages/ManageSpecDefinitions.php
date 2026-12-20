<?php

namespace App\Filament\Resources\SpecDefinitions\Pages;

use App\Filament\Resources\SpecDefinitions\SpecDefinitionResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use LaraZeus\SpatieTranslatable\Actions\LocaleSwitcher;
use LaraZeus\SpatieTranslatable\Resources\Pages\ManageRecords\Concerns\Translatable;

class ManageSpecDefinitions extends ManageRecords
{
    use Translatable;

    protected static string $resource = SpecDefinitionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            LocaleSwitcher::make(),
            CreateAction::make(),
        ];
    }
}
