<?php

namespace App\Filament\Resources\Orders;

use App\Enums\Incoterm;
use App\Enums\OrderStatus;
use App\Enums\OrganizationType;
use App\Enums\ShipmentStatus;
use App\Filament\Resources\Orders\Pages\CreateOrder;
use App\Filament\Resources\Orders\Pages\EditOrder;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Filament\Resources\Orders\RelationManagers\LoadsRelationManager;
use App\Filament\Resources\QuoteRequests\QuoteRequestResource;
use App\Filament\Resources\Shipments\RelationManagers\ShipmentsRelationManager;
use App\Filament\Support\LogisticsFields;
use App\Filament\Support\TonsInput;
use App\Models\Order;
use App\Support\Weight;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** What merchants bought, and how much of it is on trucks. */
class OrderResource extends Resource
{
    protected static ?string $model = Order::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static ?int $navigationSort = 3;

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $recordTitleAttribute = 'reference';

    public static function getModelLabel(): string
    {
        return __('loads.resources.order.one');
    }

    public static function getPluralModelLabel(): string
    {
        return __('loads.resources.order.many');
    }

    public static function getNavigationGroup(): string
    {
        return __('logistics.nav_group');
    }

    public static function label(Order $order): string
    {
        return implode(' · ', [$order->reference, $order->merchant->name, $order->product->localized('name')->text, Weight::label($order->quantity_kg)]);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('merchant_id')->label(__('loads.fields.merchant'))->required()->searchable()->preload()
                ->relationship('merchant', 'name', fn (Builder $query) => $query->where('type', OrganizationType::Merchant)),
            TextInput::make('contract_reference')->label(__('loads.fields.contract_reference'))->maxLength(40)->extraInputAttributes(['dir' => 'ltr']),
            LogisticsFields::product()->required(),
            TonsInput::make('quantity_kg')->label(__('loads.fields.quantity'))->required(),
            LogisticsFields::site('destination_site_id', __('loads.fields.destination'))->required(),
            Select::make('incoterm')->label(__('loads.fields.incoterm'))->options(Incoterm::class),
            Select::make('status')->label(__('loads.fields.status'))->options(OrderStatus::class)->default(OrderStatus::Confirmed)->required()->selectablePlaceholder(false),
            Textarea::make('notes')->label(__('loads.fields.notes'))->rows(3)->maxLength(5000)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['merchant', 'product', 'destination'])
                ->withSum(['shipments as arranged' => fn (Builder $shipments) => $shipments->where('status', '!=', ShipmentStatus::Cancelled)], 'planned_kg'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('reference')->label(__('loads.fields.reference'))->searchable()->sortable()->copyable()->fontFamily('mono')->weight('medium')
                    ->description(fn (Order $record): ?string => $record->contract_reference),
                TextColumn::make('merchant.name')->label(__('loads.fields.merchant'))->searchable(),
                TextColumn::make('product')->label(__('loads.fields.product'))->state(fn (Order $record): string => $record->product->localized('name')->text),
                TextColumn::make('quantity_kg')->label(__('loads.fields.quantity'))->sortable()->alignEnd()->formatStateUsing(fn (int $state): string => Weight::label($state)),
                TextColumn::make('arranged')->label(__('loads.fields.arranged'))->alignEnd()->state(fn (Order $record): string => Weight::label((int) $record->getAttribute('arranged'))),
                TextColumn::make('destination.name')->label(__('loads.fields.destination'))->state(fn (Order $record): string => LogisticsFields::siteLabel($record->destination)),
                TextColumn::make('status')->label(__('loads.fields.status'))->badge()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('loads.fields.status'))->options(OrderStatus::class)->multiple(),
                SelectFilter::make('merchant_id')->label(__('loads.fields.merchant'))->relationship('merchant', 'name')->searchable()->preload(),
            ])
            ->recordActions([ViewAction::make(), EditAction::make()]);
    }

    public static function infolist(Schema $schema): Schema
    {
        $entry = fn (string $name, ?string $label = null): TextEntry => TextEntry::make($name)->label(__('loads.fields.'.($label ?? $name)))->placeholder('—');

        return $schema->components([
            Grid::make(['default' => 1, 'lg' => 3])->columnSpanFull()->schema([
                Section::make(__('loads.sections.order'))->columns(2)->columnSpan(['lg' => 2])->schema([
                    $entry('merchant.name', 'merchant')->weight('semibold'),
                    $entry('contract_reference'),
                    $entry('product')->state(fn (Order $record): string => $record->product->localized('name')->text),
                    $entry('destination')->state(fn (Order $record): string => LogisticsFields::siteLabel($record->destination)),
                    $entry('incoterm'),
                    $entry('quoteRequest.reference', 'quote')->url(fn (Order $record): ?string => $record->quoteRequest ? QuoteRequestResource::getUrl('view', ['record' => $record->quoteRequest]) : null),
                    $entry('notes')->columnSpanFull(),
                ]),
                Section::make(__('loads.sections.progress'))->columns(2)->columnSpan(['lg' => 1])->schema([
                    $entry('status')->badge()->columnSpanFull(),
                    $entry('quantity_kg', 'quantity')->formatStateUsing(fn (int $state): string => Weight::label($state)),
                    $entry('arranged')->state(fn (Order $record): string => Weight::label($record->arrangedKg())),
                    $entry('left')->state(fn (Order $record): string => Weight::label(max(0, $record->quantity_kg - $record->arrangedKg()))),
                    $entry('trucks_moving')->state(fn (Order $record): int => $record->shipments()->live()->count()),
                ]),
            ]),
        ]);
    }

    public static function getRelations(): array
    {
        return [LoadsRelationManager::class, ShipmentsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOrders::route('/'),
            'create' => CreateOrder::route('/create'),
            'view' => ViewOrder::route('/{record}'),
            'edit' => EditOrder::route('/{record}/edit'),
        ];
    }
}
