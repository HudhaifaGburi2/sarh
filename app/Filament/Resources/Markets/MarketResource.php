<?php

namespace App\Filament\Resources\Markets;

use App\Filament\Resources\Markets\Pages\ManageMarkets;
use App\Filament\Support\TranslationStatusColumn;
use App\Models\Market;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use LaraZeus\SpatieTranslatable\Resources\Concerns\Translatable;

/** Countries on the markets map. */
class MarketResource extends Resource
{
    use Translatable;

    protected static ?string $model = Market::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGlobeAlt;

    protected static ?int $navigationSort = 50;

    // Sentence case in English ("Products and grades"), as everywhere on the site.
    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getModelLabel(): string
    {
        return __('admin.resources.market.one');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.resources.market.many');
    }

    public static function getNavigationGroup(): string
    {
        return __('admin.nav.catalogue');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')->label(__('admin.fields.name'))->required()->maxLength(120),
                TextInput::make('country_iso3')->label(__('admin.fields.country_iso3'))
                    ->required()->length(3)->regex('/^[A-Z]{3}$/')->unique(ignoreRecord: true)
                    ->helperText(__('admin.hints.country_iso3'))
                    ->dehydrateStateUsing(fn (?string $state): ?string => $state === null ? null : strtoupper($state))
                    ->extraInputAttributes(['dir' => 'ltr', 'style' => 'text-transform: uppercase']),
                TextInput::make('latitude')->label(__('admin.fields.latitude'))->numeric()->minValue(-90)->maxValue(90),
                TextInput::make('longitude')->label(__('admin.fields.longitude'))->numeric()->minValue(-180)->maxValue(180),
                Toggle::make('is_active')->label(__('admin.fields.is_active'))->default(true),
                TextInput::make('sort')->label(__('admin.fields.sort'))->numeric()->minValue(0)->default(0),
                Textarea::make('notes')->label(__('admin.fields.notes'))->helperText(__('admin.hints.notes'))->rows(3)->columnSpanFull(),
            ])
            ->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort')
            ->reorderable('sort')
            ->columns([
                TextColumn::make('name')->label(__('admin.fields.name'))->searchable()->weight('medium'),
                TextColumn::make('country_iso3')->label(__('admin.fields.country_iso3'))->fontFamily('mono')->searchable(),
                ToggleColumn::make('is_active')->label(__('admin.fields.is_active')),
                TranslationStatusColumn::make(),
            ])
            ->filters([
                TernaryFilter::make('is_active')->label(__('admin.fields.is_active')),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageMarkets::route('/'),
        ];
    }
}
