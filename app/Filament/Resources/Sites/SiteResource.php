<?php

namespace App\Filament\Resources\Sites;

use App\Enums\Axis;
use App\Enums\SiteType;
use App\Filament\Resources\Sites\Pages\ManageSites;
use App\Filament\Support\LogisticsFields;
use App\Filament\Support\PhoneInput;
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
            TextInput::make('city')->label(__('logistics.fields.city'))->maxLength(80),
            TextInput::make('latitude')->label(__('logistics.fields.latitude'))->numeric()->minValue(-90)->maxValue(90)->requiredWith('longitude'),
            TextInput::make('longitude')->label(__('logistics.fields.longitude'))->numeric()->minValue(-180)->maxValue(180)->requiredWith('latitude'),
            TextInput::make('contact_name')->label(__('logistics.fields.contact_name'))->maxLength(120),
            PhoneInput::make('contact_phone_e164')->label(__('logistics.fields.contact_phone')),
            LogisticsFields::products()->columnSpanFull(),
            Toggle::make('needs_permit')->label(__('permits.fields.needs_permit'))->helperText(__('permits.hints.needs_permit'))->columnSpanFull()
                ->visible(fn (Get $get): bool => $get('type') === SiteType::Manufacturer || $get('type') === SiteType::Manufacturer->value),
            Select::make('axis')->label(__('permits.fields.axis'))->options(Axis::class)->placeholder(__('permits.hints.axis_usual'))->helperText(__('permits.hints.axis'))
                ->hidden(fn (Get $get): bool => $get('type') === SiteType::Manufacturer || $get('type') === SiteType::Manufacturer->value),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label(__('logistics.fields.name'))->searchable()->sortable()->weight('medium'),
                TextColumn::make('type')->label(__('logistics.fields.type'))->badge()->color('gray'),
                TextColumn::make('organization.name')->label(__('logistics.fields.organization'))->searchable()->placeholder('—'),
                TextColumn::make('country_iso3')->label(__('logistics.fields.country'))
                    ->formatStateUsing(fn (string $state): string => Countries::name($state))->description(fn (Site $record): ?string => $record->city),
            ])
            ->filters([
                SelectFilter::make('type')->label(__('logistics.fields.type'))->options(SiteType::class),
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
