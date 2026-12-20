<?php

namespace App\Filament\Resources\PackingTypes\Pages;

use App\Filament\Resources\PackingTypes\PackingTypeResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use LaraZeus\SpatieTranslatable\Actions\LocaleSwitcher;
use LaraZeus\SpatieTranslatable\Resources\Pages\ManageRecords\Concerns\Translatable;

class ManagePackingTypes extends ManageRecords
{
    use Translatable;

    protected static string $resource = PackingTypeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            LocaleSwitcher::make(),
            CreateAction::make(),
        ];
    }
}
