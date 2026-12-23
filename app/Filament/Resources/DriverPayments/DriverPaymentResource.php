<?php

namespace App\Filament\Resources\DriverPayments;

use App\Enums\PaymentMethod;
use App\Filament\Resources\DriverPayments\Pages\ListDriverPayments;
use App\Filament\Resources\Shipments\ShipmentResource;
use App\Models\DriverPayment;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Summarizer;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/** Every payment to drivers and cargo companies, for the accounts. They are made on the shipment's page. */
class DriverPaymentResource extends Resource
{
    protected static ?string $model = DriverPayment::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?int $navigationSort = 6;

    protected static bool $hasTitleCaseModelLabel = false;

    public static function getModelLabel(): string
    {
        return __('pay.resources.one');
    }

    public static function getPluralModelLabel(): string
    {
        return __('pay.resources.many');
    }

    public static function getNavigationGroup(): string
    {
        return __('logistics.nav_group');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['shipment.driver', 'shipment.carrier', 'creator']))
            ->defaultSort(fn (Builder $query): Builder => $query->latest('paid_on')->latest('id'))
            ->recordUrl(fn (DriverPayment $record): string => ShipmentResource::getUrl('view', ['record' => $record->shipment]))
            ->columns([
                TextColumn::make('paid_on')->label(__('pay.fields.paid_on'))->date('Y-m-d')->sortable(),
                TextColumn::make('to')->label(__('pay.fields.to'))->state(fn (DriverPayment $record): ?string => $record->shipment->carrier->name ?? $record->shipment->driver?->full_name)
                    ->description(fn (DriverPayment $record): ?string => $record->shipment->carrier ? $record->shipment->driver?->full_name : null),
                TextColumn::make('amount')->label(__('pay.fields.amount'))->state(fn (DriverPayment $record): string => Money::text($record->amount, $record->currency))->weight('semibold')
                    ->extraAttributes(['dir' => 'ltr'])
                    ->color(fn (DriverPayment $record): ?string => $record->isVoid() ? 'gray' : null)
                    // Two currencies are never added up.
                    ->summarize(Summarizer::make()->label(__('pay.fields.total'))->using(fn (QueryBuilder $query): string => $query->clone()->whereNull('voided_at')
                        ->groupBy('currency')->selectRaw('currency, SUM(amount) AS total')->pluck('total', 'currency')
                        ->map(fn (string $total, string $currency): string => Money::text($total, $currency))->implode(' · ') ?: '—')),
                TextColumn::make('method')->label(__('pay.fields.method'))
                    ->description(fn (DriverPayment $record): ?string => $record->reference),
                TextColumn::make('shipment.tracking_no')->label(__('pay.fields.shipment'))->searchable()->fontFamily('mono'),
                TextColumn::make('creator.name')->label(__('pay.fields.by'))->toggleable(),
                TextColumn::make('voided_at')->label(__('pay.fields.state'))->badge()
                    ->state(fn (DriverPayment $record): string => $record->isVoid() ? __('pay.fields.voided') : __('pay.state.paid'))
                    ->color(fn (DriverPayment $record): string => $record->isVoid() ? 'danger' : 'success')
                    ->tooltip(fn (DriverPayment $record): ?string => $record->void_reason),
            ])
            ->filters([
                Filter::make('paid_on')->schema([
                    DatePicker::make('from')->label(__('pay.fields.from')),
                    DatePicker::make('until')->label(__('pay.fields.until')),
                ])->query(fn (Builder $query, array $data): Builder => $query
                    ->when($data['from'] ?? null, fn (Builder $query, string $day) => $query->whereDate('paid_on', '>=', $day))
                    ->when($data['until'] ?? null, fn (Builder $query, string $day) => $query->whereDate('paid_on', '<=', $day))),
                SelectFilter::make('method')->label(__('pay.fields.method'))->options(PaymentMethod::class),
                TernaryFilter::make('voided_at')->label(__('pay.fields.voided'))->nullable(),
            ])
            ->recordActions([
                Action::make('open')->label(__('pay.actions.open'))->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                    ->url(fn (DriverPayment $record): string => ShipmentResource::getUrl('view', ['record' => $record->shipment])),
            ]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => ListDriverPayments::route('/')];
    }
}
