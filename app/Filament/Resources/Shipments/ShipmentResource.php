<?php

namespace App\Filament\Resources\Shipments;

use App\Enums\CertificateStatus;
use App\Enums\PayState;
use App\Enums\ShipmentStatus;
use App\Enums\SiteType;
use App\Filament\Resources\Drivers\DriverResource;
use App\Filament\Resources\Loads\LoadResource;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Shipments\Pages\CreateShipment;
use App\Filament\Resources\Shipments\Pages\ListShipments;
use App\Filament\Resources\Shipments\Pages\ViewShipment;
use App\Filament\Support\CertificateActions;
use App\Filament\Support\CustomsActions;
use App\Filament\Support\DeliveryActions;
use App\Filament\Support\FactoryPayActions;
use App\Filament\Support\LogisticsFields;
use App\Filament\Support\PayActions;
use App\Filament\Support\TonsInput;
use App\Filament\Support\WeighSlipActions;
use App\Loads\GroupMessage;
use App\Models\Load;
use App\Models\Order;
use App\Models\Shipment;
use App\Orders\ContractFactory;
use App\Shipments\ExpectedArrival;
use App\Support\Weight;
use App\WeighSlips\RecordWeighSlip;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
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
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/** Every truck with its load, where it stands and what happened on the way. */
class ShipmentResource extends Resource
{
    protected static ?string $model = Shipment::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMap;

    protected static ?int $navigationSort = 2;

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $recordTitleAttribute = 'tracking_no';

    public static function getModelLabel(): string
    {
        return __('shipments.resources.one');
    }

    public static function getPluralModelLabel(): string
    {
        return __('shipments.resources.many');
    }

    public static function getNavigationGroup(): string
    {
        return __('logistics.nav_group');
    }

    /** @return list<string> */
    public static function getGloballySearchableAttributes(): array
    {
        return ['tracking_no', 'plate', 'driver.full_name', 'order.reference', 'order.contract_reference'];
    }

    /** A truck without an announcement: our own stock, or a driver found by phone. */
    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('order_id')->label(__('shipments.fields.order'))->helperText(__('loads.hints.no_order'))->placeholder(__('loads.fields.order_none'))
                ->options(fn (): array => LogisticsFields::orders())
                ->searchable()->live()->columnSpanFull()
                ->afterStateUpdated(function (Set $set, mixed $state): void {
                    if ($order = Order::query()->find($state)) {
                        $set('product_id', $order->product_id);
                        $set('destination_site_id', $order->destination_site_id);
                        if ($factory = ContractFactory::of($order)) {
                            $set('loading_site_id', $factory->id);
                        }
                    }
                }),
            LogisticsFields::product()->required(),
            TonsInput::make('planned_kg', 100)->label(__('shipments.fields.planned_kg'))->required()->live(onBlur: true)
                ->belowContent(fn (Get $get): ?Text => LogisticsFields::warnTooMany($get('order_id'), 1, Weight::kg($get('planned_kg')))),
            LogisticsFields::loadingSite()->required(),
            LogisticsFields::site('destination_site_id', __('loads.fields.destination'))->required()
                ->different('loading_site_id')->validationMessages(['different' => __('loads.errors.same_site')]),
            LogisticsFields::site('border_site_id', __('customs.fields.border'), type: SiteType::Border)->helperText(__('customs.hints.border_load')),
            DatePicker::make('planned_loading_on')->label(__('shipments.fields.planned_loading_on'))->required()
                ->rule(fn (): string => 'after_or_equal:'.Load::today())->validationMessages(['after_or_equal' => __('loads.errors.past')]),
            LogisticsFields::driver()->label(__('shipments.fields.driver'))->placeholder(__('shipments.fields.none')),
            ...LogisticsFields::fee(),
            LogisticsFields::factoryRate()->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        $tz = (string) config('sarh.display_timezone');

        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['product', 'loadingSite', 'destination', 'driver', 'order.merchant'])
                ->withMax('events', 'occurred_at'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('tracking_no')->label(__('shipments.fields.tracking_no'))->searchable()->sortable()->copyable()->fontFamily('mono')->weight('medium')
                    ->description(fn (Shipment $record): ?string => $record->order?->merchant->name),
                TextColumn::make('order.reference')->label(__('shipments.fields.order'))->searchable(['reference', 'contract_reference'])->placeholder('—')->fontFamily('mono')->toggleable()
                    ->description(fn (Shipment $record): ?string => $record->order?->contract_reference),
                TextColumn::make('driver.full_name')->label(__('shipments.fields.driver'))->searchable()->placeholder(__('shipments.fields.none'))
                    ->description(fn (Shipment $record): ?string => $record->plate),
                TextColumn::make('product')->label(__('loads.fields.product'))->state(fn (Shipment $record): string => $record->product->localized('name')->text)
                    ->description(fn (Shipment $record): string => Weight::label($record->planned_kg)),
                TextColumn::make('destination.name')->label(__('loads.fields.route'))
                    ->state(fn (Shipment $record): string => GroupMessage::place($record->destination, app()->getLocale()))
                    ->description(fn (Shipment $record): string => $record->loadingSite->name),
                TextColumn::make('planned_loading_on')->label(__('shipments.fields.planned_loading_on'))->date('Y-m-d')->sortable()->placeholder('—'),
                TextColumn::make('status')->label(__('shipments.fields.status'))->badge()->sortable(),
                TextColumn::make('pay')->label(__('pay.section'))->badge()->state(fn (Shipment $record): PayState => $record->payState())->toggleable(),
                TextColumn::make('events_max_occurred_at')->label(__('shipments.fields.updated'))->since($tz)->dateTimeTooltip('Y-m-d H:i', $tz)->sortable(),
            ])
            ->filters([
                Filter::make('live')->label(__('shipments.filters.live'))->toggle()->query(fn (Builder $query) => $query->whereIn('status', ShipmentStatus::live())),
                Filter::make('no_certificate')->label(__('shipments.filters.no_certificate'))->toggle()->query(fn (Builder $query) => $query->whereIn('status', ShipmentStatus::live())
                    ->whereHas('loadingSite', fn (Builder $site) => $site->where('type', SiteType::Manufacturer))
                    ->whereDoesntHave('certificate', fn (Builder $certificate) => $certificate->where('status', CertificateStatus::Confirmed))),
                SelectFilter::make('status')->label(__('shipments.fields.status'))->options(ShipmentStatus::class)->multiple(),
                SelectFilter::make('carrier_id')->label(__('shipments.fields.carrier'))->relationship('carrier', 'name')->searchable()->preload(),
                SelectFilter::make('loading_site_id')->label(__('loads.fields.loading_site'))->relationship('loadingSite', 'name')->searchable()->preload(),
            ])
            ->recordActions([ViewAction::make()]);
    }

    public static function infolist(Schema $schema): Schema
    {
        $tz = (string) config('sarh.display_timezone');
        $entry = fn (string $name, ?string $label = null): TextEntry => TextEntry::make($name)->label(__('shipments.fields.'.($label ?? $name)))->placeholder('—');
        $load = fn (string $name, ?string $label = null): TextEntry => $entry($name)->label(__('loads.fields.'.($label ?? $name)));

        return $schema->components([
            Grid::make(['default' => 1, 'lg' => 3])->columnSpanFull()->schema([
                Group::make([
                    Section::make(__('shipments.sections.trip'))->columns(2)->schema([
                        $load('product')->state(fn (Shipment $record): string => $record->product->localized('name')->text)->weight('semibold'),
                        $entry('planned_kg')->formatStateUsing(fn (int $state): string => Weight::label($state)),
                        $load('loadingSite', 'loading_site')->state(fn (Shipment $record): string => LogisticsFields::siteLabel($record->loadingSite))->url(fn (Shipment $record): ?string => $record->loadingSite->mapUrl())->openUrlInNewTab(),
                        $load('destination')->state(fn (Shipment $record): string => LogisticsFields::siteLabel($record->destination))->url(fn (Shipment $record): ?string => $record->destination->mapUrl())->openUrlInNewTab(),
                        $entry('planned_loading_on')->date('Y-m-d'),
                        $entry('expected')->label(__('partners.expected.action'))->placeholder('—')->state(function (Shipment $record): ?string {
                            $expected = ExpectedArrival::of($record);

                            return $expected?->isUsual ? __('partners.expected.usual', ['day' => $expected->day->toDateString()]) : $expected?->day->toDateString();
                        }),
                        $entry('order')->state(fn (Shipment $record): string => $record->order ? OrderResource::label($record->order) : __('loads.fields.order_none'))
                            ->url(fn (Shipment $record): ?string => $record->order ? OrderResource::getUrl('view', ['record' => $record->order]) : null),
                        $entry('load')->state(fn (Shipment $record): ?string => $record->load_id ? __('loads.number', ['number' => $record->load_id]) : null)
                            ->url(fn (Shipment $record): ?string => $record->load_id ? LoadResource::getUrl('view', ['record' => $record->load_id]) : null),
                    ]),
                    Section::make(__('shipments.sections.carrier'))->columns(2)->schema([
                        $entry('driver.full_name', 'driver')->placeholder(__('shipments.fields.none'))->weight('semibold')
                            ->url(fn (Shipment $record): ?string => $record->driver_id ? DriverResource::getUrl('view', ['record' => $record->driver_id]) : null),
                        $entry('driver.user.phone_e164', 'phone')->copyable()->extraAttributes(['dir' => 'ltr'])->url(fn (?string $state): ?string => $state ? "tel:{$state}" : null),
                        $entry('plate')->extraAttributes(['dir' => 'ltr']),
                        $entry('trailer_plate')->extraAttributes(['dir' => 'ltr']),
                        $entry('carrier.name', 'carrier')->placeholder(__('shipments.fields.independent')),
                    ]),
                    Section::make(Str::ucfirst(__('certificates.resources.one')))->key('certificate-section')->headerActions(CertificateActions::all())->schema([
                        ViewEntry::make('certificate')->hiddenLabel()->view('filament.shipments.certificate', ['tz' => $tz]),
                    ])->visible(fn (Shipment $record): bool => $record->needsCertificate()),
                    Section::make(__('weighing.section'))->key('weigh-slip-section')->headerActions(WeighSlipActions::all())->schema([
                        ViewEntry::make('weighSlip')->hiddenLabel()->view('filament.shipments.weigh-slip', ['tz' => $tz]),
                    ])->visible(fn (Shipment $record): bool => RecordWeighSlip::isExpected($record)),
                    Section::make(__('customs.sections.shipment'))->key('customs-section')->headerActions([CustomsActions::open()])->schema([
                        ViewEntry::make('customs')->hiddenLabel()->view('filament.customs.shipment'),
                    ])->visible(fn (Shipment $record): bool => $record->crossesBorder()),
                    Section::make(__('shipments.sections.delivery'))->key('delivery-section')->headerActions(DeliveryActions::all())->schema([
                        ViewEntry::make('delivery')->hiddenLabel()->view('filament.shipments.delivery', ['tz' => $tz]),
                    ])->visible(fn (Shipment $record): bool => ! $record->status->isBeforeLoading() && $record->status !== ShipmentStatus::Cancelled),
                    Section::make(__('pay.section'))->key('pay-section')->headerActions(PayActions::all())->schema([
                        ViewEntry::make('pay')->hiddenLabel()->view('filament.shipments.pay'),
                    ])->visible(fn (Shipment $record): bool => $record->driver_id !== null),
                    Section::make(__('factory_pay.section'))->key('factory-section')->headerActions([FactoryPayActions::price()])->schema([
                        ViewEntry::make('factory')->hiddenLabel()->view('filament.shipments.factory'),
                    ])->visible(fn (Shipment $record): bool => $record->driver_id !== null && ($record->needsCertificate() || $record->factory_rate !== null)),
                ])->columnSpan(['lg' => 2]),
                Group::make([
                    Section::make(__('shipments.sections.status'))->schema([
                        $entry('status')->badge(),
                        $entry('last_location')->state(fn (Shipment $record): ?string => $record->lastLocation?->recorded_at->setTimezone($tz)->format('Y-m-d H:i'))
                            ->placeholder(__('shipments.delivery.no_location'))->url(fn (Shipment $record): ?string => $record->lastLocation?->mapUrl())->openUrlInNewTab()
                            ->visible(fn (Shipment $record): bool => $record->driver_id !== null),
                    ]),
                    Section::make(__('shipments.sections.timeline'))->schema([
                        ViewEntry::make('timeline')->hiddenLabel()->view('filament.shipments.timeline', ['tz' => $tz]),
                    ]),
                ])->columnSpan(['lg' => 1]),
            ]),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListShipments::route('/'),
            'create' => CreateShipment::route('/create'),
            'view' => ViewShipment::route('/{record}'),
        ];
    }
}
