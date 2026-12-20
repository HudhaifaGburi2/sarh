<?php

namespace App\Filament\Support;

use App\Enums\QuoteStatus;
use App\Models\QuoteRequest;
use App\Models\User;
use App\Quotes\QuoteExport;
use App\WhatsApp\WhatsAppChannel;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The quote pipeline's actions, shared by the table, the request page and the board. */
final class QuoteActions
{
    /** wa.me with the customer's number and the reply template, in the request's language. */
    public static function reply(): Action
    {
        return Action::make('reply')
            ->label(__('quote.admin.actions.reply'))
            ->icon(Heroicon::OutlinedChatBubbleLeftRight)
            ->color('success')
            ->url(fn (QuoteRequest $record): string => app(WhatsAppChannel::class)->replyLink($record))
            ->openUrlInNewTab()
            ->authorize('update');
    }

    /** New status, with an optional note for the team. */
    public static function status(): Action
    {
        return Action::make('status')
            ->label(__('quote.admin.actions.status'))
            ->icon(Heroicon::OutlinedArrowsRightLeft)
            ->color('gray')
            ->fillForm(fn (QuoteRequest $record): array => ['status' => $record->status])
            ->schema([
                Select::make('status')->label(__('quote.admin.fields.status'))->options(QuoteStatus::class)->required()->native(false),
                Textarea::make('note')->label(__('quote.admin.fields.note_optional'))->rows(3)->maxLength(2000),
            ])
            ->action(function (QuoteRequest $record, array $data): void {
                self::changeStatus($record, QuoteStatus::from($data['status'] instanceof QuoteStatus ? $data['status']->value : (string) $data['status']), $data['note'] ?? null);

                Notification::make()->title(__('quote.admin.actions.status_done'))->success()->send();
            })
            ->authorize('update');
    }

    public static function assign(): Action
    {
        return Action::make('assign')
            ->label(__('quote.admin.actions.assign'))
            ->icon(Heroicon::OutlinedUserPlus)
            ->color('gray')
            ->fillForm(fn (QuoteRequest $record): array => ['assigned_to' => $record->assigned_to ?? auth()->id()])
            ->schema([
                Select::make('assigned_to')->label(__('quote.admin.fields.assignee'))
                    ->options(fn (): array => self::salesStaff())
                    ->placeholder(__('quote.admin.fields.unassigned')),
            ])
            ->action(function (QuoteRequest $record, array $data): void {
                $record->update(['assigned_to' => $data['assigned_to'] ?: null]);

                Notification::make()->title(__('quote.admin.actions.assign_done'))->success()->send();
            })
            ->authorize('update');
    }

    public static function statusBulk(): BulkAction
    {
        return BulkAction::make('status')
            ->label(__('quote.admin.actions.status'))
            ->icon(Heroicon::OutlinedArrowsRightLeft)
            ->schema([
                Select::make('status')->label(__('quote.admin.fields.status'))->options(QuoteStatus::class)->required()->native(false),
            ])
            ->action(function (Collection $records, array $data): void {
                $status = $data['status'] instanceof QuoteStatus ? $data['status'] : QuoteStatus::from((string) $data['status']);
                foreach ($records as $record) {
                    if ($record instanceof QuoteRequest) {
                        self::changeStatus($record, $status);
                    }
                }

                Notification::make()->title(__('quote.admin.actions.status_done'))->success()->send();
            })
            ->authorize('update')
            ->deselectRecordsAfterCompletion();
    }

    public static function exportBulk(): BulkAction
    {
        return BulkAction::make('export')
            ->label(__('quote.admin.actions.export'))
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->action(fn (Collection $records): StreamedResponse => QuoteExport::download(
                QuoteRequest::query()->whereKey($records->modelKeys())->latest('id'),
            ));
    }

    public static function changeStatus(QuoteRequest $record, QuoteStatus $status, ?string $note = null): void
    {
        $record->update(['status' => $status]);

        if (filled($note)) {
            $record->notes()->create(['user_id' => auth()->id(), 'body' => trim((string) $note)]);
        }
    }

    /** @return array<int, string> staff who can work on requests */
    public static function salesStaff(): array
    {
        return User::permission('quotes.manage')->orderBy('name')->pluck('name', 'id')->all();
    }
}
