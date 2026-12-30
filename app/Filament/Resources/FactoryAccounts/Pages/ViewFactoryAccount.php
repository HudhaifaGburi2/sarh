<?php

namespace App\Filament\Resources\FactoryAccounts\Pages;

use App\Filament\Resources\FactoryAccounts\FactoryAccountResource;
use App\Filament\Support\FactoryPayActions;
use App\Models\Site;
use Filament\Resources\Pages\ViewRecord;

/** @property Site $record */
class ViewFactoryAccount extends ViewRecord
{
    protected static string $resource = FactoryAccountResource::class;

    public function getTitle(): string
    {
        return $this->record->name;
    }

    protected function getHeaderActions(): array
    {
        return [FactoryPayActions::pay()->after(fn () => $this->dispatch('$refresh'))];
    }
}
