<?php

namespace App\Filament\Resources\Products\Schemas;

use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\RelationManagers\GalleryRelationManager;
use App\Filament\Support\PhotoUpload;
use App\Filament\Support\SeoFields;
use App\Filament\Support\SortInput;
use App\Models\PackingType;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\SpecDefinition;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Livewire;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rules\Unique;

class ProductForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Tabs::make('product')
                    ->persistTabInQueryString()
                    ->columnSpanFull()
                    ->tabs([
                        Tab::make(__('admin.tabs.general'))->key('general')->schema(self::general()),
                        Tab::make(__('admin.tabs.specs'))->key('specs')->schema(self::specs()),
                        Tab::make(__('admin.tabs.gallery'))->key('gallery')
                            ->hiddenOn('create')
                            ->schema([
                                Livewire::make(GalleryRelationManager::class, fn (Product $record): array => [
                                    'ownerRecord' => $record,
                                    'pageClass' => EditProduct::class,
                                ])->key('gallery'),
                            ]),
                        Tab::make(__('admin.tabs.documents'))->key('documents')->schema([
                            Grid::make(['default' => 1, 'md' => 3])->schema([
                                PhotoUpload::pdf('spec_sheet')->label(__('admin.fields.spec_sheet'))->columnSpan(['md' => 2]),
                                PhotoUpload::documentLanguage('spec_sheet'),
                                PhotoUpload::pdf('msds')->label(__('admin.fields.msds'))->columnSpan(['md' => 2]),
                                PhotoUpload::documentLanguage('msds'),
                            ]),
                        ]),
                        Tab::make(__('admin.tabs.seo'))->key('seo')->schema(
                            SeoFields::make('name', 'summary', fn (?Product $record, string $locale): string => url(
                                $locale.'/products/'.($record?->category->slug ?? '…').'/'.($record->slug ?? '…'),
                            )),
                        ),
                    ]),
            ]);
    }

    /** @return list<mixed> */
    private static function general(): array
    {
        return [
            Grid::make(2)->schema([
                Select::make('category_id')->label(__('admin.fields.category'))
                    ->options(fn (): array => ProductCategory::query()->ordered()->get()
                        ->mapWithKeys(fn (ProductCategory $category): array => [$category->id => $category->name])->all())
                    ->required()->live(),
                TextInput::make('name')->label(__('admin.fields.name'))->required()->maxLength(120),
                TextInput::make('slug')->label(__('admin.fields.slug'))
                    ->required()->maxLength(96)->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')
                    ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule, Get $get): Unique => $rule->where('category_id', $get('category_id')))
                    ->helperText(__('admin.hints.slug'))
                    ->extraInputAttributes(['dir' => 'ltr']),
                TextInput::make('grade_code')->label(__('admin.fields.grade_code'))->maxLength(64)
                    ->helperText(__('admin.hints.grade_code'))->extraInputAttributes(['dir' => 'ltr']),
                TextInput::make('standard')->label(__('admin.fields.standard'))->maxLength(128)
                    ->placeholder('ASTM D946 / EN 12591')->extraInputAttributes(['dir' => 'ltr']),
                TextInput::make('origin')->label(__('admin.fields.origin'))->maxLength(80),
                Textarea::make('summary')->label(__('admin.fields.summary'))->required()->rows(2)->maxLength(240)->columnSpanFull(),
                RichEditor::make('description')->label(__('admin.fields.description'))
                    ->toolbarButtons([['bold', 'italic', 'link'], ['h2', 'h3'], ['bulletList', 'orderedList'], ['undo', 'redo']])
                    ->columnSpanFull(),
                TagsInput::make('loading_ports')->label(__('admin.fields.loading_ports'))->helperText(__('admin.hints.loading_ports')),
                TextInput::make('min_order_mt')->label(__('admin.fields.min_order_mt'))->numeric()->minValue(0)->maxValue(99999999)->suffix('MT'),
                TextInput::make('density_min')->label(__('admin.fields.density_min'))->numeric()->minValue(0.1)->maxValue(5)
                    ->helperText(__('admin.hints.density'))->extraInputAttributes(['dir' => 'ltr'])->requiredWith('density_max'),
                TextInput::make('density_max')->label(__('admin.fields.density_max'))->numeric()->minValue(0.1)->maxValue(5)->gte('density_min')
                    ->extraInputAttributes(['dir' => 'ltr'])->requiredWith('density_min'),
                TextInput::make('hs_code')->label(__('customs.fields.hs_code'))->helperText(__('customs.hints.hs_code'))->regex('/^[0-9.]{4,12}$/')->extraInputAttributes(['dir' => 'ltr']),
                CheckboxList::make('packing_options')->label(__('admin.fields.packing_options'))
                    ->options(fn (): array => PackingType::query()->ordered()->get()
                        ->mapWithKeys(fn (PackingType $type): array => [$type->key => $type->name])->all())
                    ->columns(2)->columnSpanFull(),
                Toggle::make('is_published')->label(__('admin.fields.is_published')),
                Toggle::make('is_featured')->label(__('admin.fields.is_featured')),
                SortInput::make(),
            ]),
            Section::make(__('admin.fields.hero'))->schema([PhotoUpload::make('hero')->label(__('admin.fields.hero'))->hiddenLabel()]),
        ];
    }

    /** @return list<mixed> */
    private static function specs(): array
    {
        $definitions = fn (): array => SpecDefinition::query()->ordered()->get()
            ->mapWithKeys(fn (SpecDefinition $definition): array => [
                $definition->id => trim($definition->label.($definition->unit ? " ({$definition->unit})" : '')),
            ])->all();

        return [
            Repeater::make('specs')->label(__('admin.fields.specs'))->defaultItems(0)
                ->relationship()
                ->orderColumn('sort')
                ->helperText(__('admin.hints.value'))
                ->addActionLabel(__('admin.actions.add_spec'))
                ->columns(12)
                ->schema([
                    Select::make('spec_definition_id')->label(__('admin.fields.spec'))
                        ->options($definitions)->required()->searchable()
                        ->disableOptionsWhenSelectedInSiblingRepeaterItems()
                        ->columnSpan(['default' => 12, 'lg' => 4]),
                    TextInput::make('value_min')->label(__('admin.fields.value_min'))->numeric()->minValue(-9999999999)->maxValue(9999999999)
                        ->extraInputAttributes(['dir' => 'ltr'])->columnSpan(['default' => 6, 'lg' => 2]),
                    TextInput::make('value_max')->label(__('admin.fields.value_max'))->numeric()->minValue(-9999999999)->maxValue(9999999999)
                        ->extraInputAttributes(['dir' => 'ltr'])->columnSpan(['default' => 6, 'lg' => 2]),
                    TextInput::make('value_text')->label(__('admin.fields.value_text'))->maxLength(80)
                        ->columnSpan(['default' => 12, 'lg' => 3]),
                    Toggle::make('is_typical')->label(__('admin.fields.is_typical'))->inline(false)
                        ->columnSpan(['default' => 12, 'lg' => 1]),
                ]),
            Select::make('key_specs')->label(__('admin.fields.key_specs'))
                ->helperText(__('admin.hints.key_specs'))
                ->options($definitions)->multiple()->maxItems(3)->searchable(),
        ];
    }
}
