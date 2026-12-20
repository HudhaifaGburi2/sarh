<?php

namespace App\Filament\Resources\Products\Tables;

use App\Filament\Support\PublishActions;
use App\Filament\Support\TranslationStatusColumn;
use App\Models\Product;
use App\Models\ProductCategory;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\SpatieMediaLibraryImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;

class ProductsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('sort')
            ->reorderable('sort')
            ->modifyQueryUsing(fn ($query) => $query->with(['category', 'media']))
            ->columns([
                SpatieMediaLibraryImageColumn::make('gallery')->label('')->collection('gallery')->conversion('thumb-jpg')
                    // Website photos: plain URLs, not the temporary links Filament makes for private disks.
                    ->visibility('public')
                    ->imageHeight(48)->square()->limit(1),
                TextColumn::make('name')->label(__('admin.fields.name'))->searchable()->weight('medium')
                    ->description(fn (Product $record): ?string => $record->standard),
                TextColumn::make('grade_code')->label(__('admin.fields.grade_code'))->fontFamily('mono')->searchable(),
                TextColumn::make('category.name')->label(__('admin.fields.category'))->badge(),
                IconColumn::make('is_featured')->label(__('admin.fields.is_featured'))->boolean()->toggleable(),
                ToggleColumn::make('is_published')->label(__('admin.fields.is_published')),
                TranslationStatusColumn::make(),
                TextColumn::make('updated_at')->label(__('admin.fields.updated_at'))->since()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('category_id')->label(__('admin.fields.category'))
                    ->options(fn (): array => ProductCategory::query()->ordered()->get()
                        ->mapWithKeys(fn (ProductCategory $category): array => [$category->id => $category->name])->all()),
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
