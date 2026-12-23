<?php

namespace App\Filament\Resources\PackingTypes;

use App\Filament\Resources\PackingTypes\Pages\ManagePackingTypes;
use App\Filament\Support\TranslationStatusColumn;
use App\Models\PackingType;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use LaraZeus\SpatieTranslatable\Resources\Concerns\Translatable;

/** Ways a grade can be packed and shipped (drums, jumbo bags, flexitank, bulk). */
class PackingTypeResource extends Resource
{
    use Translatable;

    protected static ?string $model = PackingType::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBox;

    protected static ?int $navigationSort = 40;

    // Sentence case in English ("Products and grades"), as everywhere on the site.
    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getModelLabel(): string
    {
        return __('admin.resources.packing_type.one');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.resources.packing_type.many');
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
                TextInput::make('key')->label(__('admin.fields.key'))
                    ->disabled(fn (?PackingType $record): bool => (bool) $record?->isUsed())
                    ->required()->maxLength(64)->alphaDash()->unique(ignoreRecord: true)
                    ->extraInputAttributes(['dir' => 'ltr']),
                Textarea::make('description')->label(__('admin.fields.description'))->rows(3)->columnSpanFull(),
                TextInput::make('icon')->label(__('admin.fields.icon'))->maxLength(32)
                    ->helperText(__('admin.hints.icon'))->extraInputAttributes(['dir' => 'ltr']),
                TextInput::make('sort')->label(__('admin.fields.sort'))->numeric()->minValue(0)->default(0),
            ])
            ->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort')
            ->reorderable('sort')
            ->columns([
                TextColumn::make('name')->label(__('admin.fields.name'))->searchable()->weight('medium')
                    ->description(fn (PackingType $record): ?string => $record->description),
                TextColumn::make('key')->label(__('admin.fields.key'))->fontFamily('mono')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('icon')->label(__('admin.fields.icon'))->fontFamily('mono'),
                TranslationStatusColumn::make(),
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
            'index' => ManagePackingTypes::route('/'),
        ];
    }
}
