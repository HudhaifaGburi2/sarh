<?php

namespace App\Filament\Resources\QuoteRequests\Pages;

use App\Filament\Resources\QuoteRequests\QuoteRequestResource;
use App\Filament\Support\OfferAction;
use App\Filament\Support\QuoteActions;
use App\Models\QuoteRequest;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\ViewRecord;

class ViewQuoteRequest extends ViewRecord
{
    protected static string $resource = QuoteRequestResource::class;

    protected function getHeaderActions(): array
    {
        return [
            OfferAction::make()->after(fn () => $this->dispatch('offer-sent')),
            QuoteActions::reply(),
            QuoteActions::status(),
            QuoteActions::assign(),
            QuoteActions::order(),
            // An order keeps the request it came from.
            DeleteAction::make()->disabled(fn (QuoteRequest $record): bool => $record->orders->isNotEmpty())
                ->tooltip(fn (QuoteRequest $record): ?string => $record->orders->isNotEmpty() ? __('quote.admin.actions.delete_ordered') : null),
        ];
    }
}
