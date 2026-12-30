<?php

namespace App\Filament\Resources\FactoryAccounts\RelationManagers;

use App\Enums\ShipmentStatus;
use App\Filament\Resources\Shipments\ShipmentResource;
use App\Models\Shipment;
use App\Support\Money;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** The trucks loaded at this factory, with what each one costs. */
class TripsRelationManager extends RelationManager
{
    protected static string $relationship = 'shipments';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('factory_pay.trips');
    }

    public function table(Table $table): Table
    {
        $kg = fn (?int $kg): ?string => $kg === null ? null : number_format($kg);

        return $table->modelLabel(__('shipments.resources.one'))->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['weighSlip', 'certificate', 'product'])->whereNotNull('driver_id')->where('status', '!=', ShipmentStatus::Cancelled))
            ->recordUrl(fn (Shipment $record): string => ShipmentResource::getUrl('view', ['record' => $record]))
            ->columns([
                TextColumn::make('tracking_no')->label(__('shipments.fields.tracking_no'))->searchable()->fontFamily('mono')->description(fn (Shipment $record): ?string => $record->certificate?->certificate_no),
                TextColumn::make('product')->label(__('loads.fields.product'))->state(fn (Shipment $record): string => $record->product->localized('name')->text)->description(fn (Shipment $record): ?string => $record->plate),
                TextColumn::make('net')->label(__('factory_pay.fields.net'))->state(fn (Shipment $record): ?string => $kg($record->weighSlip?->isConfirmed() ? $record->weighSlip->net_kg : null))->placeholder('—'),
                TextColumn::make('factory_less_kg')->label(__('factory_pay.fields.less'))->state(fn (Shipment $record): ?string => $kg($record->factory_less_kg ?: null))->placeholder('—'),
                TextColumn::make('factory_rate')->label(__('factory_pay.fields.rate'))->state(fn (Shipment $record): ?string => $record->factory_rate === null ? null : Money::text($record->factory_rate, 'USD'))->placeholder('—'),
                TextColumn::make('factory_due')->label(__('factory_pay.fields.due'))->state(fn (Shipment $record): ?string => $record->factory_due === null ? null : Money::text($record->factory_due, 'USD'))->placeholder('—')->weight('semibold'),
                TextColumn::make('status')->label(__('shipments.fields.status'))->badge(),
            ])
            ->filters([TernaryFilter::make('factory_due')->label(__('factory_pay.fields.due'))->nullable()]);
    }
}
