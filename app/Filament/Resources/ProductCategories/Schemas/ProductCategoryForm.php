<?php

namespace App\Filament\Resources\ProductCategories\Schemas;

use App\Enums\ProductColor;
use App\Filament\Support\PhotoUpload;
use App\Filament\Support\SeoFields;
use App\Models\ProductCategory;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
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
                        TextInput::make('sort')->label(__('admin.fields.sort'))->numeric()->minValue(0)->default(0),
                        Toggle::make('is_published')->label(__('admin.fields.is_published')),
                    ]),
                Section::make(__('admin.fields.hero'))
                    ->columnSpanFull()
                    ->schema([PhotoUpload::make('hero')->hiddenLabel()]),
                Section::make(__('admin.tabs.seo'))
                    ->columnSpanFull()
                    ->collapsed()
                    ->schema(SeoFields::make('name', 'tagline', fn (?ProductCategory $record, string $locale): string => url($locale.'/products/'.($record->slug ?? '…')))),
            ]);
    }
}
