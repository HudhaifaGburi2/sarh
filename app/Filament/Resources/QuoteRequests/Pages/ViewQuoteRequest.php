<?php

namespace App\Filament\Resources\QuoteRequests\Pages;

use App\Filament\Resources\QuoteRequests\QuoteRequestResource;
use App\Filament\Support\QuoteActions;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\ViewRecord;

class ViewQuoteRequest extends ViewRecord
{
    protected static string $resource = QuoteRequestResource::class;

    protected function getHeaderActions(): array
    {
        return [
            QuoteActions::reply(),
            QuoteActions::status(),
            QuoteActions::assign(),
            QuoteActions::order(),
            DeleteAction::make(),
        ];
    }
}
