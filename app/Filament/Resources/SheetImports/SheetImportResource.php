<?php

namespace App\Filament\Resources\SheetImports;

use App\Filament\Resources\SheetImports\Pages\ListSheetImports;
use App\Filament\Resources\SheetImports\Pages\ViewSheetImport;
use App\Models\SheetImport;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** The Excel files that came back from manufacturers, and what became of each row. */
class SheetImportResource extends Resource
{
    protected static ?string $model = SheetImport::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTableCells;

    protected static ?int $navigationSort = 5;

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $recordTitleAttribute = 'file_name';

    public static function getModelLabel(): string
    {
        return __('certificates.resources.sheet');
    }

    public static function getPluralModelLabel(): string
    {
        return __('certificates.resources.sheets');
    }

    public static function getNavigationGroup(): string
    {
        return __('logistics.nav_group');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        $tz = (string) config('sarh.display_timezone');
        $count = fn (string $name, string $color): TextColumn => TextColumn::make($name)->label(__("certificates.sheet.result.{$name}"))->badge()
            ->color(fn (int $state): string => $state > 0 ? $color : 'gray');

        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['loadingSite', 'creator']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label(__('certificates.fields.uploaded'))->dateTime('Y-m-d H:i', $tz)->sortable()
                    ->description(fn (SheetImport $record): string => $record->creator->name),
                TextColumn::make('loadingSite.name')->label(__('certificates.fields.site'))->searchable()->description(fn (SheetImport $record): string => $record->file_name),
                $count('confirmed', 'success'), $count('needs_review', 'warning'), $count('refused', 'danger'), $count('unchanged', 'gray'),
            ])
            ->recordActions([ViewAction::make()]);
    }

    public static function infolist(Schema $schema): Schema
    {
        $tz = (string) config('sarh.display_timezone');

        return $schema->components([
            Section::make()->columns(3)->columnSpanFull()->schema([
                TextEntry::make('loadingSite.name')->label(__('certificates.fields.site')),
                TextEntry::make('created_at')->label(__('certificates.fields.uploaded'))->dateTime('Y-m-d H:i', $tz),
                TextEntry::make('creator.name')->label(__('certificates.fields.by')),
            ]),
            Section::make(__('certificates.sheet.report'))->columnSpanFull()->schema([
                ViewEntry::make('rows')->hiddenLabel()->view('filament.shipments.sheet-report'),
            ]),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListSheetImports::route('/'), 'view' => ViewSheetImport::route('/{record}')];
    }
}
