<?php

namespace App\Filament\Resources\Sites;

use App\Enums\Axis;
use App\Enums\Governorate;
use App\Enums\SiteType;
use App\Enums\TruckBody;
use App\Filament\Resources\Sites\Pages\ManageSites;
use App\Filament\Support\LogisticsFields;
use App\Filament\Support\PhoneInput;
use App\Models\Product;
use App\Models\Site;
use App\Support\Countries;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Manufacturers' loading sites, borders, ports and customers' places. */
class SiteResource extends Resource
{
    protected static ?string $model = Site::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMapPin;

    protected static ?int $navigationSort = 30;

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getModelLabel(): string
    {
        return __('logistics.resources.site.one');
    }

    public static function getPluralModelLabel(): string
    {
        return __('logistics.resources.site.many');
    }

    public static function getNavigationGroup(): string
    {
        return __('logistics.nav_group');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->label(__('logistics.fields.name'))->required()->maxLength(160)->columnSpanFull(),
            Select::make('type')->label(__('logistics.fields.type'))->options(SiteType::class)->required()->native(false)->default(SiteType::Manufacturer)->live(),
            Select::make('organization_id')->label(__('logistics.fields.organization'))->relationship('organization', 'name')->searchable()->preload(),
            Select::make('country_iso3')->label(__('logistics.fields.country'))->options(fn (): array => Countries::all())->searchable()->required()->default('IRQ'),
            Select::make('governorate')->label(__('logistics.fields.governorate'))->options(Governorate::class)->searchable(),
            TextInput::make('city')->label(__('logistics.fields.city'))->maxLength(80),
            TextInput::make('latitude')->label(__('logistics.fields.latitude'))->numeric()->minValue(-90)->maxValue(90)->requiredWith('longitude'),
            TextInput::make('longitude')->label(__('logistics.fields.longitude'))->numeric()->minValue(-180)->maxValue(180)->requiredWith('latitude'),
            TextInput::make('contact_name')->label(__('logistics.fields.contact_name'))->maxLength(120),
            PhoneInput::make('contact_phone_e164')->label(__('logistics.fields.contact_phone')),
            LogisticsFields::products()->columnSpanFull(),
            TextInput::make('other_products')->label(__('register.admin.other_products'))->maxLength(300)->visible(self::isFactory(...)),
            TextInput::make('trucks_per_day')->label(__('register.admin.trucks'))->integer()->minValue(1)->maxValue(2000)->visible(self::isFactory(...)),
            Select::make('truck_bodies')->label(__('register.admin.bodies'))->options(TruckBody::class)->multiple()->visible(self::isFactory(...))
                ->dehydrateStateUsing(fn (?array $state): ?array => array_values(array_map(fn (mixed $body): string => $body instanceof TruckBody ? $body->value : (string) $body, $state ?? [])) ?: null),
            TextInput::make('loading_hours')->label(__('register.admin.hours'))->maxLength(120)->visible(self::isFactory(...)),
            Toggle::make('needs_permit')->label(__('permits.fields.needs_permit'))->helperText(__('permits.hints.needs_permit'))->columnSpanFull()
                ->visible(self::isFactory(...)),
            Select::make('axis')->label(__('permits.fields.axis'))->options(Axis::class)->placeholder(__('permits.hints.axis_usual'))->helperText(__('permits.hints.axis'))
                ->hidden(self::isFactory(...)),
        ]);
    }

    private static function isFactory(Get $get): bool
    {
        return in_array($get('type'), [SiteType::Manufacturer, SiteType::Manufacturer->value], true);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['products', 'organization']))
            ->columns([
                TextColumn::make('name')->label(__('logistics.fields.name'))->searchable()->sortable()->weight('medium'),
                TextColumn::make('type')->label(__('logistics.fields.type'))->badge()->color('gray'),
                TextColumn::make('organization.name')->label(__('logistics.fields.organization'))->searchable()->placeholder('—'),
                TextColumn::make('country_iso3')->label(__('logistics.fields.country'))
                    ->formatStateUsing(fn (string $state): string => Countries::name($state))->description(fn (Site $record): ?string => $record->city),
                TextColumn::make('supplies')->label(__('logistics.fields.products'))->state(fn (Site $record): array => $record->products->map(fn (Product $product): string => $product->localized('name')->text)->all())
                    ->badge()->limitList(3)->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('type')->label(__('logistics.fields.type'))->options(SiteType::class),
                SelectFilter::make('product')->label(__('register.admin.supplies'))->searchable()->options(fn (): array => LogisticsFields::productNames())
                    ->query(fn (Builder $query, array $data): Builder => $query->when($data['value'] ?? null, fn (Builder $its, mixed $product) => $its->whereHas('products', fn (Builder $one) => $one->whereKey($product)))),
                SelectFilter::make('governorate')->label(__('logistics.fields.governorate'))->options(Governorate::class)->searchable(),
                TrashedFilter::make(),
            ])
            ->recordActions([
                Action::make('map')->label(__('logistics.fields.map'))->icon(Heroicon::OutlinedMap)->color('gray')
                    ->url(fn (Site $record): ?string => $record->mapUrl())->openUrlInNewTab()
                    ->visible(fn (Site $record): bool => $record->mapUrl() !== null),
                EditAction::make(),
                DeleteAction::make(),
                RestoreAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageSites::route('/')];
    }
}
