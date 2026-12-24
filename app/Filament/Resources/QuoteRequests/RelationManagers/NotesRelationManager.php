<?php

namespace App\Filament\Resources\QuoteRequests\RelationManagers;

use App\Models\QuoteNote;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Textarea;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** The team's notes on a request: calls, offers sent, follow-ups. */
class NotesRelationManager extends RelationManager
{
    protected static string $relationship = 'notes';

    /** A handful of short notes: load them with the page, not after it. */
    protected static bool $isLazy = false;

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('quote.admin.notes.title');
    }

    protected static function getModelLabel(): string
    {
        return __('quote.admin.notes.one');
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Textarea::make('body')->label(__('quote.admin.fields.note'))->required()->rows(4)->maxLength(2000)->columnSpanFull(),
        ]);
    }

    public function table(Table $table): Table
    {
        $tz = (string) config('sarh.display_timezone');

        return $table
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading(__('quote.admin.notes.empty'))
            ->columns([
                TextColumn::make('body')->label(__('quote.admin.fields.note'))->wrap(),
                TextColumn::make('author.name')->label(__('quote.admin.fields.author'))->placeholder('—'),
                TextColumn::make('created_at')->label(__('quote.admin.fields.written_at'))->since($tz)->dateTimeTooltip('Y-m-d H:i', $tz),
            ])
            ->headerActions([
                CreateAction::make()
                    ->mutateDataUsing(fn (array $data): array => [...$data, 'user_id' => auth()->id()]),
            ])
            ->recordActions([
                DeleteAction::make()->visible(fn (QuoteNote $record): bool => $record->user_id === auth()->id()),
            ]);
    }
}
