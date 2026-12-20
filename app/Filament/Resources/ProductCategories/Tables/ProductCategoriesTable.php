<?php

namespace App\Filament\Resources\ProductCategories\Tables;

use App\Filament\Support\PublishActions;
use App\Filament\Support\TranslationStatusColumn;
use App\Models\ProductCategory;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Tables\Columns\SpatieMediaLibraryImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;

class ProductCategoriesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('sort')
            ->reorderable('sort')
            ->modifyQueryUsing(fn ($query) => $query->withCount('products'))
            ->columns([
                SpatieMediaLibraryImageColumn::make('hero')->label('')->collection('hero')->conversion('thumb-jpg')
                    // Website photos: plain URLs, not the temporary links Filament makes for private disks.
                    ->visibility('public')
                    ->imageHeight(48)->square(),
                TextColumn::make('name')->label(__('admin.fields.name'))->searchable()->weight('medium')
                    ->description(fn (ProductCategory $record): ?string => $record->tagline),
                TextColumn::make('product_color')->label(__('admin.fields.product_color'))->badge(),
                TextColumn::make('products_count')->label(__('admin.fields.products_count'))->numeric(),
                ToggleColumn::make('is_published')->label(__('admin.fields.is_published')),
                TranslationStatusColumn::make(),
                TextColumn::make('updated_at')->label(__('admin.fields.updated_at'))->since()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                TernaryFilter::make('is_published')->label(__('admin.fields.is_published')),
                TrashedFilter::make(),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    ...PublishActions::bulk(),
                    DeleteBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ]);
    }
}
