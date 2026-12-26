<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Filament\Resources\Loads\LoadResource;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Support\DriverSheetActions;
use App\Models\Order;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

class ViewOrder extends ViewRecord
{
    protected static string $resource = OrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('announce')->label(__('loads.actions.announce'))->icon(Heroicon::OutlinedMegaphone)->color('success')
                ->visible(fn (): bool => LoadResource::canCreate())
                ->url(fn (Order $record): string => LoadResource::getUrl('create', ['order' => $record->id])),
            DriverSheetActions::forTrips(),
            EditAction::make(),
        ];
    }
}
