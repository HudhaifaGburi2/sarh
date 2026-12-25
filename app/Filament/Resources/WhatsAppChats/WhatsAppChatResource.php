<?php

namespace App\Filament\Resources\WhatsAppChats;

use App\Filament\Resources\Drivers\DriverResource;
use App\Filament\Resources\WhatsAppChats\Pages\ListWhatsAppChats;
use App\Models\WhatsAppConversation;
use App\Support\Phone;
use App\Support\WhatsApp;
use App\WhatsApp\Bot\Language;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Transport › WhatsApp chats: who writes to the bot, and who asked for a person. Staff answer on WhatsApp itself. */
class WhatsAppChatResource extends Resource
{
    protected static ?string $model = WhatsAppConversation::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static ?string $slug = 'driver-chats';

    protected static ?int $navigationSort = 40;

    protected static bool $hasTitleCaseModelLabel = false;

    public static function getModelLabel(): string
    {
        return __('bot.admin.chat');
    }

    public static function getPluralModelLabel(): string
    {
        return __('bot.admin.chats');
    }

    public static function getNavigationGroup(): string
    {
        return __('logistics.nav_group');
    }

    public static function shouldRegisterNavigation(): bool
    {
        return (bool) config('sarh.features.whatsapp_bot') && parent::shouldRegisterNavigation();
    }

    public static function getNavigationBadge(): ?string
    {
        $waiting = WhatsAppConversation::query()->whereNotNull('needs_person_at')->count();

        return $waiting > 0 ? (string) $waiting : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    /** @return Builder<WhatsAppConversation> */
    public static function getEloquentQuery(): Builder
    {
        return WhatsAppConversation::query()->with(['user.driver', 'user.organizations']);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('last_inbound_at', 'desc')
            ->emptyStateHeading(__('bot.admin.nobody'))
            ->columns([
                TextColumn::make('user.name')->label(__('bot.admin.sender'))->placeholder('—')->searchable()
                    ->description(fn (WhatsAppConversation $record): ?string => $record->user?->driver?->status->getLabel() ?? ($record->user?->organizations->pluck('name')->implode('، ') ?: null)),
                TextColumn::make('needs_person_at')->label(__('bot.admin.needs_person'))->since()->sortable()->placeholder('—')->badge()->color('warning'),
                TextColumn::make('phone_e164')->label(__('bot.admin.phone'))->placeholder(__('bot.admin.hidden'))
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where('phone_e164', 'like', Phone::pattern($search)))
                    ->formatStateUsing(fn (string $state): string => Phone::international($state))->extraCellAttributes(['dir' => 'ltr']),
                TextColumn::make('locale')->label(__('bot.admin.language'))->placeholder('—')
                    ->formatStateUsing(fn (string $state): string => Language::ALL[$state][0] ?? $state),
                TextColumn::make('last_inbound_at')->label(__('bot.admin.last'))->since()->sortable(),
            ])
            ->filters([
                Filter::make('waiting')->label(__('bot.admin.only_waiting'))->query(fn (Builder $query): Builder => $query->whereNotNull('needs_person_at')),
            ])
            ->recordActions([
                Action::make('write')->label(__('bot.admin.write'))->icon(Heroicon::OutlinedChatBubbleLeftRight)
                    ->visible(fn (WhatsAppConversation $record): bool => $record->phone_e164 !== null)
                    ->url(fn (WhatsAppConversation $record): string => WhatsApp::to((string) $record->phone_e164))->openUrlInNewTab(),
                Action::make('file')->label(__('bot.admin.open_file'))->icon(Heroicon::OutlinedIdentification)->color('gray')
                    ->visible(fn (WhatsAppConversation $record): bool => $record->user?->driver !== null)
                    ->url(fn (WhatsAppConversation $record): string => DriverResource::getUrl('view', ['record' => $record->user?->driver])),
                Action::make('done')->label(__('bot.admin.done'))->icon(Heroicon::OutlinedCheck)->color('success')
                    ->authorize('update')->visible(fn (WhatsAppConversation $record): bool => $record->needs_person_at !== null)
                    ->action(fn (WhatsAppConversation $record) => $record->update(['needs_person_at' => null])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListWhatsAppChats::route('/')];
    }
}
