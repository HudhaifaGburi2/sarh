<?php

namespace App\Filament\Resources\Orders;

use App\Enums\Incoterm;
use App\Enums\OrderStatus;
use App\Enums\OrganizationType;
use App\Enums\TrucksBy;
use App\Filament\Resources\Orders\Pages\CreateOrder;
use App\Filament\Resources\Orders\Pages\EditOrder;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Filament\Resources\Orders\RelationManagers\LoadsRelationManager;
use App\Filament\Resources\QuoteRequests\QuoteRequestResource;
use App\Filament\Resources\Shipments\RelationManagers\ShipmentsRelationManager;
use App\Filament\Support\LogisticsFields;
use App\Filament\Support\TonsInput;
use App\Merchants\MerchantOrders;
use App\Models\Order;
use App\Models\Site;
use App\Orders\ContractFactory;
use App\Support\Weight;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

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
        return implode(' · ', array_filter([$order->reference, $order->contract_reference, $order->merchant->name, $order->product->localized('name')->text, Weight::label($order->quantity_kg)]));
    }

    /** @return list<string> the contract, the offer and the client lead to the order too */
    public static function getGloballySearchableAttributes(): array
    {
        return ['reference', 'contract_reference', 'quoteRequest.reference', 'merchant.name'];
    }

    public static function form(Schema $schema): Schema
    {
        // Loads and trucks have gone out for this client and this product.
        $hasTrucks = fn (?Order $record): bool => $record?->hasTrucks() ?? false;
        $frozen = fn (?Order $record): ?string => $hasTrucks($record) ? __('loads.hints.order_frozen') : null;

        return $schema->columns(2)->components([
            Select::make('merchant_id')->label(__('loads.fields.merchant'))->required()->searchable()->preload()
                ->relationship('merchant', 'name', fn (Builder $query) => $query->where('type', OrganizationType::Merchant))->disabled($hasTrucks)->helperText($frozen),
            LogisticsFields::contract(fn (Get $get, ?Model $record): array => [
                (int) $get('merchant_id'), null, $record instanceof Order ? $record : null,
            ]),
            // Before the factory: those that supply it are offered first.
            LogisticsFields::product()->required()->live()->disabled($hasTrucks)->helperText($frozen),
            LogisticsFields::factory()->disabled(fn (?Order $record): bool => $record?->loading_site_id !== null && ContractFactory::isFixed($record))
                ->helperText(fn (?Order $record, Get $get): string => match (true) {
                    $record?->loading_site_id !== null && ContractFactory::isFixed($record) => __('loads.hints.factory_frozen'),
                    // What the chosen factory said about its loading, to know before trucks are sent.
                    default => LogisticsFields::siteFacts(Site::query()->find($get('loading_site_id'))) ?: __('loads.hints.factory'),
                }),
            TonsInput::make('quantity_kg')->label(__('loads.fields.quantity'))->required(),
            LogisticsFields::site('destination_site_id', __('loads.fields.destination'))->required(),
            Select::make('incoterm')->label(__('loads.fields.incoterm'))->options(Incoterm::class),
            Select::make('trucks_by')->label(__('permits.fields.trucks_by'))->options(TrucksBy::class)->default(TrucksBy::Us)->required()->selectablePlaceholder(false)
                ->disabled($hasTrucks)->helperText(fn (?Order $record): string => $frozen($record) ?? __('permits.hints.trucks_by')),
            // Later it changes with the buttons on the order's page, because loads and trucks follow it.
            Select::make('status')->label(__('loads.fields.status'))->options(fn (): array => collect([OrderStatus::Requested, OrderStatus::Confirmed])->mapWithKeys(fn (OrderStatus $status): array => [$status->value => $status->getLabel()])->all())
                ->default(OrderStatus::Confirmed->value)->required()->selectablePlaceholder(false)->visibleOn('create'),
            Textarea::make('notes')->label(__('loads.fields.notes'))->rows(3)->maxLength(5000)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['merchant', 'product', 'destination', 'shipments.weighSlip', 'shipments.certificate']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('reference')->label(__('loads.fields.reference'))->searchable(['reference', 'contract_reference'])->sortable()->copyable()->fontFamily('mono')->weight('medium')
                    ->description(fn (Order $record): ?string => $record->contract_reference),
                TextColumn::make('merchant.name')->label(__('loads.fields.merchant'))->searchable(),
                TextColumn::make('product')->label(__('loads.fields.product'))->state(fn (Order $record): string => $record->product->localized('name')->text),
                TextColumn::make('quantity_kg')->label(__('loads.fields.quantity'))->sortable()->alignEnd()->formatStateUsing(fn (int $state): string => Weight::label($state)),
                TextColumn::make('arranged')->label(__('loads.fields.arranged'))->alignEnd()->state(fn (Order $record): string => Weight::label($record->arrangedKg())),
                TextColumn::make('destination.name')->label(__('loads.fields.destination'))->state(fn (Order $record): string => LogisticsFields::siteLabel($record->destination)),
                TextColumn::make('status')->label(__('loads.fields.status'))->badge()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('loads.fields.status'))->options(OrderStatus::class)->multiple(),
                SelectFilter::make('merchant_id')->label(__('loads.fields.merchant'))->relationship('merchant', 'name')->searchable()->preload(),
                SelectFilter::make('product_id')->label(__('loads.fields.product'))->options(fn (): array => LogisticsFields::productNames())->searchable(),
                SelectFilter::make('loading_site_id')->label(__('loads.fields.factory'))->relationship('loadingSite', 'name')->searchable()->preload(),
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
                    $entry('contract_reference')->fontFamily('mono')->copyable(),
                    $entry('factory')->state(fn (Order $record): ?string => $record->loadingSite ? LogisticsFields::siteLabel($record->loadingSite) : null),
                    $entry('product')->state(fn (Order $record): string => $record->product->localized('name')->text),
                    $entry('destination')->state(fn (Order $record): string => LogisticsFields::siteLabel($record->destination)),
                    $entry('incoterm'),
                    $entry('trucks_by')->label(__('permits.fields.trucks_by')),
                    $entry('quoteRequest.reference', 'quote')->url(fn (Order $record): ?string => $record->quoteRequest ? QuoteRequestResource::getUrl('view', ['record' => $record->quoteRequest]) : null),
                    $entry('notes')->columnSpanFull(),
                ]),
                Section::make(__('loads.sections.progress'))->columns(2)->columnSpan(['lg' => 1])->schema([
                    $entry('status')->badge()->columnSpanFull(),
                    $entry('quantity_kg', 'quantity')->formatStateUsing(fn (int $state): string => Weight::label($state)),
                    $entry('arranged')->state(fn (Order $record): string => Weight::label($record->arrangedKg())),
                    $entry('announced')->state(fn (Order $record): string => Weight::label($record->announcedKg())),
                    $entry('left')->label(fn (Order $record): string => __($record->leftKg() < 0 ? 'loads.fields.too_much' : 'loads.fields.left'))
                        ->state(fn (Order $record): string => Weight::label(abs($record->leftKg())))->color(fn (Order $record): ?string => $record->leftKg() < 0 ? 'danger' : null),
                    $entry('delivered')->state(fn (Order $record): string => Weight::label(MerchantOrders::progress($record)['delivered'])),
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
