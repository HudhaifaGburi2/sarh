<?php

namespace App\Filament\Resources\QuoteRequests\RelationManagers;

use App\Enums\MessageStatus;
use App\Filament\Support\OfferAction;
use App\Models\QuoteOffer;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\On;

/** The prices sent for a request, and whether they reached the client (ADR 0035). */
class OffersRelationManager extends RelationManager
{
    protected static string $relationship = 'offers';

    protected static bool $isLazy = false;

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('quote.admin.offer.many');
    }

    /** A price was sent from the button at the top of the page. */
    #[On('offer-sent')]
    public function showNewOffer(): void {}

    public function table(Table $table): Table
    {
        $tz = (string) config('sarh.display_timezone');

        return $table
            ->paginated(false)
            ->emptyStateHeading(__('quote.admin.offer.empty'))
            ->modifyQueryUsing(fn ($query) => $query->with(['quoteRequest', 'sender']))
            ->columns([
                TextColumn::make('number')->label(__('quote.admin.offer.number'))->state(fn (QuoteOffer $record): string => $record->number())->fontFamily('mono')->copyable(),
                TextColumn::make('price_per_ton')->label(__('quote.admin.offer.price'))->state(fn (QuoteOffer $record): string => Money::text($record->price_per_ton, $record->currency))->weight('semibold')
                    ->description(fn (QuoteOffer $record): string => __('quote.admin.offer.total', ['total' => Money::text($record->total(), $record->currency)])),
                TextColumn::make('valid_until')->label(__('quote.admin.offer.valid_until'))->date('Y-m-d')->color(fn (QuoteOffer $record): ?string => $record->isExpired() ? 'danger' : null),
                TextColumn::make('delivery')->label(__('quote.admin.offer.delivery'))->badge()
                    ->state(fn (QuoteOffer $record): string => self::delivery($record))->formatStateUsing(fn (string $state): string => __("quote.admin.offer.states.{$state}"))
                    ->color(fn (string $state): string => match ($state) {
                        'failed' => 'danger', 'delivered', 'read' => 'success', 'by_hand' => 'gray', default => 'info',
                    }),
                TextColumn::make('sender.name')->label(__('quote.admin.fields.author'))->placeholder('—')
                    ->description(fn (QuoteOffer $record): string => (string) $record->created_at?->timezone($tz)->format('Y-m-d H:i')),
            ])
            ->recordActions([
                Action::make('text')->label(__('quote.admin.offer.show'))->icon(Heroicon::OutlinedEye)->color('gray')->modalWidth('lg')
                    ->modalHeading(fn (QuoteOffer $record): string => $record->number())->modalSubmitAction(false)->modalCancelActionLabel(__('quote.admin.offer.close'))
                    ->modalContent(fn (QuoteOffer $record): View => view('filament.forms.message-preview', [
                        'label' => __('quote.admin.offer.as_read'), 'message' => $record->body, 'locale' => $record->language,
                        'dir' => in_array($record->language, ['ar', 'ckb'], true) ? 'rtl' : 'ltr',
                    ])),
                OfferAction::byHand(),
            ]);
    }

    /** Where the bot's message stands, or that a person sends it. */
    private static function delivery(QuoteOffer $offer): string
    {
        return match ($offer->message()?->status) {
            null => 'by_hand',
            MessageStatus::Queued, MessageStatus::Sending => 'queued',
            MessageStatus::Sent => 'sent',
            MessageStatus::Delivered => 'delivered',
            MessageStatus::Read, MessageStatus::Handled, MessageStatus::Received => 'read',
            MessageStatus::Failed => 'failed',
        };
    }
}
