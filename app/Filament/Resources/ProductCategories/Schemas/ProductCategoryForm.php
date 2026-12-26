<?php

namespace App\Filament\Resources\ProductCategories\Schemas;

use App\Enums\ProductColor;
use App\Enums\ProductFamily;
use App\Filament\Resources\ProductCategories\Pages\EditProductCategory;
use App\Filament\Resources\Products\RelationManagers\GalleryRelationManager;
use App\Filament\Support\PhotoUpload;
use App\Filament\Support\SeoFields;
use App\Filament\Support\SortInput;
use App\Models\PackingType;
use App\Models\Product;
use App\Models\ProductCategory;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Livewire;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ProductCategoryForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('name')->label(__('admin.fields.name'))->required()->maxLength(120),
                        TextInput::make('slug')->label(__('admin.fields.slug'))
                            ->required()->maxLength(96)->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')
                            ->unique(ignoreRecord: true)->helperText(__('admin.hints.slug'))
                            ->extraInputAttributes(['dir' => 'ltr']),
                        TextInput::make('tagline')->label(__('admin.fields.tagline'))->required()->maxLength(160)->columnSpanFull(),
                        Textarea::make('description')->label(__('admin.fields.description'))->rows(4)->columnSpanFull(),
                        Select::make('product_color')->label(__('admin.fields.product_color'))
                            ->options(ProductColor::class)->default(ProductColor::Custom)->required(),
                        Select::make('family')->label(__('admin.fields.family'))->options(ProductFamily::class)->helperText(__('admin.hints.family')),
                        SortInput::make(),
                        Toggle::make('is_published')->label(__('admin.fields.is_published')),
                    ]),
                Section::make(__('admin.fields.hero'))
                    ->columnSpanFull()
                    ->schema([PhotoUpload::make('hero')->label(__('admin.fields.hero'))->hiddenLabel()]),
                Section::make(__('admin.card.photos'))->description(__('admin.card.photos_hint'))
                    ->columnSpanFull()
                    ->visibleOn('edit')
                    ->schema([
                        Livewire::make(GalleryRelationManager::class, fn (ProductCategory $record): array => [
                            'ownerRecord' => $record,
                            'pageClass' => EditProductCategory::class,
                        ])->key('gallery'),
                    ]),
                Section::make(__('admin.card.title'))->description(__('admin.card.hint'))
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('inspection')->label(__('admin.card.inspection'))->helperText(__('admin.card.inspection_hint'))->maxLength(160),
                        Repeater::make('choices')->label(__('admin.card.choices'))->helperText(__('admin.card.choices_hint'))
                            ->addActionLabel(__('admin.card.add_choice'))->defaultItems(0)->maxItems(12)->reorderable()->collapsible()
                            ->itemLabel(fn (array $state): ?string => $state['name_ar'] ?? null)
                            ->columns(2)
                            ->schema([
                                TextInput::make('name_ar')->label(__('admin.card.name_ar'))->required()->maxLength(40)->distinct(),
                                TextInput::make('name_en')->label(__('admin.card.name_en'))->required()->maxLength(40)->distinct()->extraInputAttributes(['dir' => 'ltr']),
                                TextInput::make('note')->label(__('admin.card.note'))->helperText(__('admin.card.note_hint'))->maxLength(40),
                                Select::make('product_id')->label(__('admin.card.grade'))->helperText(__('admin.card.grade_hint'))
                                    ->options(fn (?ProductCategory $record): array => $record?->products()->ordered()->get()
                                        ->mapWithKeys(fn (Product $product): array => [$product->id => $product->localized('name')->text])->all() ?? []),
                            ]),
                        CheckboxList::make('packing_options')->label(__('admin.fields.packing_options'))->helperText(__('admin.card.packing_hint'))
                            ->options(fn (): array => PackingType::byKey()->map(fn (PackingType $type): string => $type->localized('name')->text)->all())
                            ->columns(2),
                    ]),
                Section::make(__('admin.tabs.seo'))
                    ->columnSpanFull()
                    ->collapsed()
                    ->schema(SeoFields::make('name', 'tagline', fn (?ProductCategory $record, string $locale): string => url($locale.'/products/'.($record->slug ?? '…')))),
            ]);
    }
}
