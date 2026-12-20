<?php

namespace App\Filament\Resources\QuoteRequests\Pages;

use App\Filament\Resources\QuoteRequests\QuoteRequestResource;
use App\Models\QuoteRequest;
use App\Quotes\QuoteExport;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ListQuoteRequests extends ListRecords
{
    protected static string $resource = QuoteRequestResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('board')
                ->label(__('quote.admin.actions.board'))
                ->icon(Heroicon::OutlinedViewColumns)
                ->color('gray')
                ->url(QuoteRequestResource::getUrl('board')),
            // Everything the current filters and search show.
            Action::make('export')
                ->label(__('quote.admin.actions.export'))
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->action(function (): StreamedResponse {
                    /** @var Builder<QuoteRequest> $query */
                    $query = $this->getFilteredSortedTableQuery() ?? QuoteRequest::query();

                    return QuoteExport::download($query);
                }),
        ];
    }
}
