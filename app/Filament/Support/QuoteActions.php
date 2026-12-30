<?php

namespace App\Filament\Support;

use App\Enums\Incoterm;
use App\Enums\OrderStatus;
use App\Enums\OrganizationType;
use App\Enums\QuoteStatus;
use App\Enums\Refusal;
use App\Filament\Resources\Orders\OrderResource;
use App\Models\Order;
use App\Models\Organization;
use App\Models\QuoteRequest;
use App\Models\User;
use App\Orders\ContractNumber;
use App\Orders\OrderFromQuote;
use App\Quotes\QuoteExport;
use App\Support\Refused;
use App\WhatsApp\WhatsAppChannel;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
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
                Attempt::quietly(fn () => self::changeStatus($record, QuoteStatus::from($data['status'] instanceof QuoteStatus ? $data['status']->value : (string) $data['status']), $data['note'] ?? null));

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

    /** The customer agreed: an order is made from the request, with their company when we do not know it yet. */
    public static function order(): Action
    {
        return Action::make('order')
            ->label(fn (QuoteRequest $record): string => __($record->orders->isEmpty() ? 'loads.actions.to_order' : 'loads.fields.order'))
            ->icon(Heroicon::OutlinedClipboardDocumentCheck)
            ->color('gray')
            ->visible(fn (QuoteRequest $record): bool => $record->orders->isEmpty() ? OrderResource::canCreate() : OrderResource::canViewAny())
            ->url(fn (QuoteRequest $record): ?string => ($order = $record->orders->first()) ? OrderResource::getUrl('view', ['record' => $order]) : null)
            ->fillForm(fn (QuoteRequest $record): array => [
                'merchant_id' => OrderFromQuote::knownMerchant($record)?->id, 'product_id' => $record->product_id, 'quantity_kg' => (int) round((float) ($record->latestOffer->quantity_mt ?? $record->quantity_mt) * 1000), 'incoterm' => $record->latestOffer->incoterm ?? $record->incoterm,
                // The offer becomes the contract: the same country and serial, today's date and the letter C.
                'contract_reference' => ContractNumber::fromOffer($record->reference),
            ])
            ->schema([
                Select::make('merchant_id')->label(__('loads.fields.merchant'))->searchable()->placeholder(fn (QuoteRequest $record): string => __('loads.fields.new_merchant', ['name' => $record->company]))
                    ->options(fn (): array => Organization::query()->where('type', OrganizationType::Merchant)->orderBy('name')->pluck('name', 'id')->all()),
                LogisticsFields::product()->required()->live(),
                TonsInput::make('quantity_kg')->label(__('loads.fields.quantity'))->required(),
                LogisticsFields::site('destination_site_id', __('loads.fields.destination'))
                    ->placeholder(fn (QuoteRequest $record): string => __('loads.fields.new_place', ['place' => implode(' · ', array_filter([$record->destination_port ?: $record->city, $record->countryName()]))])),
                Select::make('incoterm')->label(__('loads.fields.incoterm'))->options(Incoterm::class),
                LogisticsFields::contract(fn (Get $get, ?Model $record): array => [filled($get('merchant_id')) ? (int) $get('merchant_id') : null, $record instanceof QuoteRequest ? $record : null, null]),
                LogisticsFields::factory(),
            ])
            ->action(fn (QuoteRequest $record, array $data, OrderFromQuote $make) => redirect(OrderResource::getUrl('view', ['record' => Attempt::run(fn (): Order => $make($record, $data))])));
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
                $refused = [];
                foreach ($records as $record) {
                    try {
                        $record instanceof QuoteRequest && self::changeStatus($record, $status);
                    } catch (Refused $no) {
                        $refused[] = "{$record->reference}: {$no->forStaff()}";
                    }
                }

                Notification::make()->title(__('quote.admin.actions.status_done'))->success()->send();
                $refused === [] || Notification::make()->title(implode("\n", $refused))->warning()->persistent()->send();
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

    /** @throws Refused when its order goes on: a request that is an order was won */
    public static function changeStatus(QuoteRequest $record, QuoteStatus $status, ?string $note = null): void
    {
        $order = $status === QuoteStatus::Won ? null : $record->orders()->where('status', '!=', OrderStatus::Cancelled)->first();

        if ($order) {
            throw new Refused(Refusal::HasOrder, ['order' => $order->reference]);
        }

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
