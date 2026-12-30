<?php

namespace App\Filament\Resources\Loads;

use App\Enums\LoadAudience;
use App\Enums\LoadStatus;
use App\Enums\PlaceStatus;
use App\Enums\SiteType;
use App\Enums\TruckBody;
use App\Filament\Resources\Loads\Pages\CreateLoad;
use App\Filament\Resources\Loads\Pages\EditLoad;
use App\Filament\Resources\Loads\Pages\ListLoads;
use App\Filament\Resources\Loads\Pages\ViewLoad;
use App\Filament\Resources\Loads\RelationManagers\PlacesRelationManager;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Support\LogisticsFields;
use App\Filament\Support\TonsInput;
use App\Http\Resources\DriverLoadResource;
use App\Loads\GroupMessage;
use App\Models\Driver;
use App\Models\Load;
use App\Models\Order;
use App\Orders\ContractFactory;
use App\Settings\LogisticsSettings;
use App\Settings\LoyaltySettings;
use App\Support\Digits;
use App\Support\Weight;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Load announcements: what goes where, how many trucks, and which drivers took a place or
 * wait for one. Once drivers have seen a load, its cargo and road no longer change.
 */
class LoadResource extends Resource
{
    protected static ?string $model = Load::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMegaphone;

    protected static ?int $navigationSort = 1;

    protected static bool $hasTitleCaseModelLabel = false;

    public static function getModelLabel(): string
    {
        return __('loads.resources.load.one');
    }

    public static function getPluralModelLabel(): string
    {
        return __('loads.resources.load.many');
    }

    public static function getNavigationGroup(): string
    {
        return __('logistics.nav_group');
    }

    public static function getRecordTitle(?Model $record): string
    {
        return $record instanceof Load ? __('loads.number', ['number' => $record->id]) : '';
    }

    public static function form(Schema $schema): Schema
    {
        $tz = (string) config('sarh.display_timezone');
        // Drivers have agreed to what they saw.
        $seen = fn (?Load $record): bool => $record !== null && ! $record->status->isPrivate();

        return $schema->components([
            Section::make(__('loads.sections.what'))->columns(2)->columnSpanFull()->schema([
                Select::make('order_id')->label(__('loads.fields.order'))->helperText(__('loads.hints.no_order'))->placeholder(__('loads.fields.order_none'))
                    ->options(fn (?Load $record): array => LogisticsFields::orders($record?->order_id))
                    ->searchable()->live()->disabled($seen)->columnSpanFull()
                    ->afterStateUpdated(function (Set $set, mixed $state): void {
                        if ($order = Order::query()->find($state)) {
                            foreach (self::fromOrder($order) as $field => $value) {
                                $set($field, $field === 'total_quantity_kg' ? str_replace(',', '', Weight::tons($value)) : $value);
                            }
                        }
                    }),
                LogisticsFields::product()->required()->disabled($seen),
                TonsInput::make('total_quantity_kg')->label(__('loads.fields.total_quantity')),
                LogisticsFields::loadingSite()->required()->disabled($seen),
                LogisticsFields::site('destination_site_id', __('loads.fields.destination'), config('sarh.driver_countries'))->required()->disabled($seen)
                    ->different('loading_site_id')->validationMessages(['different' => __('loads.errors.same_site')]),
                LogisticsFields::site('border_site_id', __('customs.fields.border'), type: SiteType::Border)->helperText(__('customs.hints.border_load'))->columnSpanFull(),
                Toggle::make('show_total_quantity')->label(__('loads.fields.show_total_quantity'))->default(true)->columnSpanFull(),
            ]),
            Section::make(__('loads.sections.trucks'))->columns(2)->columnSpanFull()->schema([
                TextInput::make('trucks_needed')->label(__('loads.fields.trucks_needed'))->helperText(__('loads.hints.trucks_needed'))
                    ->integer()->minValue(1)->maxValue(500)->required()->disabled($seen)->live(onBlur: true),
                Select::make('truck_body')->label(__('loads.fields.truck_body'))->helperText(__('loads.hints.truck_body'))->options(TruckBody::class)->default(TruckBody::Tank)->required()->selectablePlaceholder(false)->disabled($seen),
                TonsInput::make('planned_kg_per_truck', 100)->label(__('loads.fields.planned_kg'))->required()->disabled($seen)->live(onBlur: true)
                    ->belowContent(fn (Get $get, ?Load $record): ?Text => $seen($record) ? null : LogisticsFields::warnTooMany($get('order_id'), (int) Digits::latin((string) $get('trucks_needed')), Weight::kg($get('planned_kg_per_truck')))),
                ...LogisticsFields::fee(),
                LogisticsFields::factoryRate()->columnSpanFull(),
            ]),
            Section::make(__('loads.sections.when'))->columns(2)->columnSpanFull()->schema([
                DatePicker::make('loading_from')->label(__('loads.fields.loading_from'))->required()->disabled($seen)
                    ->rule(fn (?Load $record): ?string => $record ? null : 'after_or_equal:'.Load::today())->validationMessages(['after_or_equal' => __('loads.errors.past')]),
                DatePicker::make('loading_to')->label(__('loads.fields.loading_to'))->required()->afterOrEqual('loading_from')
                    ->validationMessages(['after_or_equal' => __('loads.errors.window')]),
                DateTimePicker::make('publish_at')->label(__('loads.fields.publish_at'))->helperText(__('loads.hints.publish_at'))->seconds(false)->timezone($tz)->disabled($seen),
                DateTimePicker::make('closes_at')->label(__('loads.fields.closes_at'))->helperText(__('loads.hints.closes_at'))->seconds(false)->timezone($tz),
                TextInput::make('show_full_hours')->label(__('loads.fields.show_full_hours'))->helperText(__('loads.hints.show_full_hours'))
                    ->integer()->minValue(0)->maxValue(720)->required()->default(fn (): int => app(LogisticsSettings::class)->show_full_hours),
            ]),
            Section::make(__('loads.sections.who'))->columns(2)->columnSpanFull()->schema([
                Select::make('audience')->label(__('loads.fields.audience'))->options(LoadAudience::class)->default(LoadAudience::All)->required()->selectablePlaceholder(false)->live(),
                Select::make('chosenDrivers')->label(__('loads.fields.drivers'))->helperText(__('loads.hints.drivers'))
                    ->relationship('chosenDrivers', 'full_name', fn (Builder $query) => $query->with('vehicle')->where('status', 'approved'))
                    ->getOptionLabelFromRecordUsing(fn (Driver $record): string => LogisticsFields::driverLabel($record))
                    ->multiple()->preload()->required()
                    ->visible(fn (Get $get): bool => in_array($get('audience'), [LoadAudience::Chosen, LoadAudience::Chosen->value], true)),
                Toggle::make('early_access')->label(__('loads.fields.early_access'))->helperText(__('loads.hints.early_access'))->columnSpanFull()->disabled($seen)
                    ->default(fn (): bool => app(LoyaltySettings::class)->early_access)
                    ->visible(fn (Get $get): bool => app(LoyaltySettings::class)->is_open && in_array($get('audience'), [LoadAudience::All, LoadAudience::All->value], true)),
                Textarea::make('note')->label(__('loads.fields.note'))->rows(2)->maxLength(500)->columnSpanFull(),
            ]),
        ]);
    }

    /** @return array<string, mixed> */
    public static function fromOrder(Order $order): array
    {
        // Without a factory yet, what was chosen in the form stays.
        $factory = ContractFactory::of($order);

        return [...$factory ? ['loading_site_id' => $factory->id] : [], 'product_id' => $order->product_id, 'destination_site_id' => $order->destination_site_id, 'total_quantity_kg' => $order->quantity_kg];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['product', 'loadingSite', 'destination', 'order.merchant'])
                ->withCount(['places as waiting' => fn (Builder $places) => $places->whereIn('status', [PlaceStatus::Waiting, PlaceStatus::Offered])]))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('id')->label(__('loads.fields.number'))->sortable()->searchable()->weight('medium'),
                TextColumn::make('product')->label(__('loads.fields.product'))->state(fn (Load $record): string => $record->product->localized('name')->text)
                    ->description(fn (Load $record): ?string => $record->order?->merchant->name),
                TextColumn::make('destination.name')->label(__('loads.fields.route'))->searchable()
                    ->state(fn (Load $record): string => GroupMessage::place($record->destination, app()->getLocale()))
                    ->description(fn (Load $record): string => __('loads.fields.loading').': '.$record->loadingSite->name),
                TextColumn::make('loading_from')->label(__('loads.fields.loading'))->sortable()->state(fn (Load $record): string => GroupMessage::dates($record, app()->getLocale())),
                TextColumn::make('trucks_taken')->label(__('loads.fields.places'))->state(fn (Load $record): string => "{$record->trucks_taken} / {$record->trucks_needed}")
                    ->extraAttributes(['dir' => 'ltr'])
                    ->description(fn (Load $record): ?string => $record->getAttribute('waiting') ? PlaceStatus::Waiting->getLabel().': '.$record->getAttribute('waiting') : null),
                TextColumn::make('status')->label(__('loads.fields.status'))->badge()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('loads.fields.status'))->options(LoadStatus::class)->multiple(),
                SelectFilter::make('order_id')->label(__('loads.fields.order'))->relationship('order', 'reference')->searchable()->preload(),
            ])
            ->recordActions([ViewAction::make()]);
    }

    public static function infolist(Schema $schema): Schema
    {
        $tz = (string) config('sarh.display_timezone');
        $entry = fn (string $name, ?string $label = null): TextEntry => TextEntry::make($name)->label(__('loads.fields.'.($label ?? $name)))->placeholder('—');

        return $schema->components([
            Grid::make(['default' => 1, 'lg' => 3])->columnSpanFull()->schema([
                Group::make([
                    Section::make(__('loads.sections.what'))->columns(2)->schema([
                        $entry('product')->state(fn (Load $record): string => $record->product->localized('name')->text)->weight('semibold'),
                        $entry('total_quantity_kg', 'total_quantity')->formatStateUsing(fn (int $state): string => Weight::label($state)),
                        $entry('loadingSite', 'loading_site')->state(fn (Load $record): string => LogisticsFields::siteLabel($record->loadingSite))->url(fn (Load $record): ?string => $record->loadingSite->mapUrl())->openUrlInNewTab(),
                        $entry('destination')->state(fn (Load $record): string => LogisticsFields::siteLabel($record->destination))->url(fn (Load $record): ?string => $record->destination->mapUrl())->openUrlInNewTab(),
                        $entry('loading')->state(fn (Load $record): string => GroupMessage::dates($record, app()->getLocale())),
                        $entry('truck_body'),
                        $entry('planned_kg_per_truck', 'planned_kg')->formatStateUsing(fn (int $state): string => Weight::label($state)),
                        $entry('driver_fee')->formatStateUsing(fn (Load $record): ?string => DriverLoadResource::pay($record->driver_fee, $record->driver_fee_currency, $record->driver_rate)['text'] ?? null),
                        $entry('factory_rate')->label(__('factory_pay.fields.rate'))->formatStateUsing(fn (?string $state): ?string => LogisticsFields::money($state, 'USD')),
                        $entry('order')->state(fn (Load $record): string => $record->order ? OrderResource::label($record->order) : __('loads.fields.order_none'))
                            ->url(fn (Load $record): ?string => $record->order ? OrderResource::getUrl('view', ['record' => $record->order]) : null),
                        $entry('note')->columnSpanFull()->visible(fn (Load $record): bool => filled($record->note)),
                    ]),
                ])->columnSpan(['lg' => 2]),
                Group::make([
                    Section::make(__('loads.sections.status'))->columns(2)->schema([
                        $entry('status')->badge(),
                        $entry('places')->state(fn (Load $record): string => __('loads.fields.free', ['free' => $record->freePlaces(), 'needed' => $record->trucks_needed])),
                        $entry('audience')->columnSpanFull()->state(fn (Load $record): string => $record->audience === LoadAudience::All ? $record->audience->getLabel()
                            : $record->audience->getLabel().': '.$record->chosenDrivers->pluck('full_name')->implode(app()->getLocale() === 'ar' ? '، ' : ', ')),
                        $entry('publish_at')->dateTime('Y-m-d H:i', $tz)->visible(fn (Load $record): bool => $record->status->isPrivate() && $record->publish_at !== null),
                        $entry('opened_at')->dateTime('Y-m-d H:i', $tz),
                        $entry('public_at')->dateTime('Y-m-d H:i', $tz)->visible(fn (Load $record): bool => $record->public_at !== null),
                        $entry('closes_at')->dateTime('Y-m-d H:i', $tz),
                    ]),
                    Section::make(__('loads.fields.group_text'))->description(__('loads.hints.group_text'))->visible(fn (Load $record): bool => $record->status === LoadStatus::Open)->schema([
                        TextEntry::make('group_text')->hiddenLabel()->state(fn (Load $record): string => GroupMessage::for($record))
                            ->copyable()->extraAttributes(['dir' => 'rtl', 'style' => 'white-space: pre-line; overflow-wrap: anywhere;']),
                    ]),
                ])->columnSpan(['lg' => 1]),
            ]),
        ]);
    }

    public static function getRelations(): array
    {
        return [PlacesRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListLoads::route('/'),
            'create' => CreateLoad::route('/create'),
            'view' => ViewLoad::route('/{record}'),
            'edit' => EditLoad::route('/{record}/edit'),
        ];
    }
}
