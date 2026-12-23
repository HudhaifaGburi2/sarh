<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\QuoteRequests\QuoteRequestResource;
use App\Models\QuoteRequest;
use App\Support\Countries;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/** Dashboard: the ten latest requests (spam left out). */
class LatestQuotes extends TableWidget
{
    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return QuoteRequestResource::canViewAny();
    }

    public function table(Table $table): Table
    {
        $tz = (string) config('sarh.display_timezone');

        return $table
            ->heading(__('quote.admin.widgets.latest'))
            ->emptyStateHeading(__('quote.admin.board.empty'))
            ->query(fn () => QuoteRequest::query()->genuine()->latest()->limit(10))
            ->paginated(false)
            ->recordUrl(fn (QuoteRequest $record): string => QuoteRequestResource::getUrl('view', ['record' => $record]))
            ->columns([
                TextColumn::make('reference')->label(__('quote.admin.fields.reference'))->fontFamily('mono')->weight('medium'),
                TextColumn::make('created_at')->label(__('quote.admin.fields.received'))->since($tz)->dateTimeTooltip('Y-m-d H:i', $tz),
                TextColumn::make('company')->label(__('quote.admin.fields.customer'))
                    ->description(fn (QuoteRequest $record): string => $record->customer_name),
                TextColumn::make('product_snapshot')->label(__('quote.admin.fields.product'))
                    ->state(fn (QuoteRequest $record): string => $record->productName() ?: __('quote.admin.widgets.general')),
                TextColumn::make('quantity_mt')->label(__('quote.admin.fields.quantity'))
                    ->formatStateUsing(fn (QuoteRequest $record): string => $record->quantityLabel(app()->getLocale())),
                TextColumn::make('country_iso3')->label(__('quote.admin.fields.country'))
                    ->formatStateUsing(fn (string $state): string => Countries::name($state)),
                TextColumn::make('status')->label(__('quote.admin.fields.status'))->badge(),
            ]);
    }
}
