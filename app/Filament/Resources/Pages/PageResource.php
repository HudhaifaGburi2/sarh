<?php

namespace App\Filament\Resources\Pages;

use App\Filament\Resources\Pages\Pages\EditPage;
use App\Filament\Resources\Pages\Pages\ListPages;
use App\Filament\Resources\Pages\Schemas\PageForm;
use App\Filament\Support\TranslationStatusColumn;
use App\Models\Page;
use App\Support\Locales;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** The pages of the site map, each built from blocks. Edited, never created or deleted here. */
class PageResource extends Resource
{
    protected static ?string $model = Page::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static ?int $navigationSort = 30;

    protected static bool $hasTitleCaseModelLabel = false;

    public static function getModelLabel(): string
    {
        return __('pages.admin.one');
    }

    public static function getPluralModelLabel(): string
    {
        return __('pages.admin.many');
    }

    public static function getNavigationGroup(): string
    {
        return __('pages.admin.nav');
    }

    public static function getRecordTitle(?Model $record): string
    {
        return $record instanceof Page ? $record->localized('title')->text : '';
    }

    public static function form(Schema $schema): Schema
    {
        return PageForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('blocks'))
            ->defaultSort('sort')
            ->recordUrl(fn (Page $record): string => self::getUrl('edit', ['record' => $record]))
            ->columns([
                TextColumn::make('title')->label(__('pages.fields.page'))
                    ->state(fn (Page $record): string => $record->localized('title')->text)
                    ->description(fn (Page $record): string => (string) parse_url($record->publicUrl(Locales::SOURCE), PHP_URL_PATH))
                    ->weight('semibold'),
                TextColumn::make('blocks_count')->label(__('pages.fields.blocks'))
                    ->state(fn (Page $record): int => $record->blocks->where('is_visible', true)->count()),
                TranslationStatusColumn::make(),
                ToggleColumn::make('is_published')->label(__('pages.fields.is_published')),
                TextColumn::make('updated_at')->label(__('pages.fields.updated_at'))->since()->sortable(),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('view_on_site')->label(__('admin.actions.view_on_site'))
                    ->icon(Heroicon::OutlinedArrowTopRightOnSquare)->color('gray')
                    ->url(fn (Page $record): string => $record->publicUrl(app()->getLocale()))
                    ->openUrlInNewTab(),
            ])
            ->paginated(false);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPages::route('/'),
            'edit' => EditPage::route('/{record}/edit'),
        ];
    }
}
