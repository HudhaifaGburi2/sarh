<?php

namespace App\Filament\Resources\SpecDefinitions;

use App\Enums\SpecGroup;
use App\Filament\Resources\SpecDefinitions\Pages\ManageSpecDefinitions;
use App\Filament\Support\TranslationStatusColumn;
use App\Models\SpecDefinition;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use LaraZeus\SpatieTranslatable\Resources\Concerns\Translatable;

/** Properties grades are measured on (penetration, purity…), with unit and test method. */
class SpecDefinitionResource extends Resource
{
    use Translatable;

    protected static ?string $model = SpecDefinition::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBeaker;

    protected static ?int $navigationSort = 30;

    // Sentence case in English ("Products and grades"), as everywhere on the site.
    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $recordTitleAttribute = 'label';

    public static function getModelLabel(): string
    {
        return __('admin.resources.spec_definition.one');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.resources.spec_definition.many');
    }

    public static function getNavigationGroup(): string
    {
        return __('admin.nav.catalogue');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('label')->label(__('admin.fields.label'))->required()->maxLength(120),
                TextInput::make('key')->label(__('admin.fields.key'))
                    ->required()->maxLength(64)->alphaDash()->unique(ignoreRecord: true)
                    ->extraInputAttributes(['dir' => 'ltr']),
                TextInput::make('unit')->label(__('admin.fields.unit'))->maxLength(32)->extraInputAttributes(['dir' => 'ltr']),
                TextInput::make('test_method')->label(__('admin.fields.test_method'))->maxLength(64)
                    ->placeholder('ASTM D5')->extraInputAttributes(['dir' => 'ltr']),
                Select::make('group')->label(__('admin.fields.group'))->options(SpecGroup::class)->required(),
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
                TextColumn::make('label')->label(__('admin.fields.label'))->searchable()->weight('medium'),
                TextColumn::make('key')->label(__('admin.fields.key'))->fontFamily('mono')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('unit')->label(__('admin.fields.unit')),
                TextColumn::make('test_method')->label(__('admin.fields.test_method')),
                TextColumn::make('group')->label(__('admin.fields.group'))->badge(),
                TranslationStatusColumn::make(),
            ])
            ->filters([
                SelectFilter::make('group')->label(__('admin.fields.group'))->options(SpecGroup::class),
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
            'index' => ManageSpecDefinitions::route('/'),
        ];
    }
}
