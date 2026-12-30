<?php

namespace App\Filament\Support;

use App\Enums\Incoterm;
use App\Enums\OrderStatus;
use App\Enums\PaymentTerms;
use App\Enums\QuoteStatus;
use App\Models\QuoteOffer;
use App\Models\QuoteRequest;
use App\Models\User;
use App\Models\WhatsAppConversation;
use App\Quotes\OfferMessage;
use App\Quotes\SendOffer;
use App\Support\Digits;
use App\Support\WhatsApp;
use App\WhatsApp\Bot\Language;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Throwable;

/** "Send the price" on a quotation request (ADR 0035): the terms on one side, the message as the client reads it on the other. */
final class OfferAction
{
    public const CURRENCIES = ['USD' => 'USD', 'EUR' => 'EUR', 'IQD' => 'IQD'];

    /** The price is good for a week unless staff say otherwise. */
    private const DAYS = 7;

    public static function make(): Action
    {
        return Action::make('offer')
            ->label(fn (QuoteRequest $record): string => __($record->latestOffer ? 'quote.admin.offer.again' : 'quote.admin.offer.send'))
            ->icon(Heroicon::OutlinedBanknotes)
            ->authorize('update')
            ->visible(fn (QuoteRequest $record): bool => $record->status !== QuoteStatus::Spam && ! $record->orders->contains(fn ($order): bool => $order->status !== OrderStatus::Cancelled))
            ->modalHeading(fn (QuoteRequest $record): string => __('quote.admin.offer.title', ['number' => $record->reference]))
            ->modalDescription(fn (QuoteRequest $record): string => __('quote.admin.offer.how.'.self::how($record), ['name' => $record->customer_name]))
            ->modalWidth('5xl')->modalSubmitActionLabel(fn (QuoteRequest $record): string => __(self::how($record) === 'person' ? 'quote.admin.offer.save' : 'quote.admin.offer.submit'))
            ->fillForm(fn (QuoteRequest $record): array => self::terms($record))
            ->schema([
                Grid::make(['default' => 1, 'lg' => 2])->schema([
                    Grid::make(['default' => 1, 'sm' => 2])->schema([
                        self::amount('price_per_ton')->label(__('quote.admin.offer.price')),
                        Select::make('currency')->label(__('quote.admin.offer.currency'))->options(self::CURRENCIES)->required()->selectablePlaceholder(false)->live(),
                        self::amount('quantity_mt')->label(__('quote.admin.offer.quantity')),
                        DatePicker::make('valid_until')->label(__('quote.admin.offer.valid_until'))->required()
                            ->minDate(fn () => now((string) config('sarh.display_timezone'))->startOfDay())->live(),
                        Select::make('incoterm')->label(__('quote.admin.fields.incoterm'))->options(Incoterm::class)->live(),
                        TextInput::make('place')->label(__('quote.admin.offer.place'))->maxLength(160)->live(onBlur: true),
                        Select::make('payment_terms')->label(__('quote.admin.fields.payment'))->options(PaymentTerms::class)->live()->columnSpanFull(),
                        Textarea::make('note')->label(__('quote.admin.offer.note'))->helperText(__('quote.admin.offer.note_hint'))->rows(3)->maxLength(500)->live(debounce: 600)->columnSpanFull(),
                    ])->columnSpan(1),
                    View::make('filament.forms.message-preview')->columnSpan(1)->viewData(fn (Get $get, QuoteRequest $record): array => self::preview($record, $get)),
                ]),
            ])
            ->action(function (QuoteRequest $record, array $data, SendOffer $send): void {
                /** @var User $staff */
                $staff = auth()->user();
                $how = self::how($record);
                $offer = Attempt::quietly(fn (): QuoteOffer => $send($record, self::clean($data), self::language($record), $staff));

                Notification::make()->title(__("quote.admin.offer.done.{$how}", ['number' => $offer->number()]))->success()
                    ->when($how === 'person', fn (Notification $told) => $told->persistent()->actions([self::byHand($offer)]))->send();
            });
    }

    /** The message in staff's own WhatsApp, when the bot cannot bring it. */
    public static function byHand(?QuoteOffer $offer = null): Action
    {
        return Action::make('by_hand')->label(__('quote.admin.offer.open'))->icon(Heroicon::OutlinedChatBubbleLeftRight)->color('success')
            ->url(fn (?QuoteOffer $record): string => self::link($offer ?? $record))->openUrlInNewTab();
    }

    private static function link(?QuoteOffer $offer): string
    {
        return $offer ? WhatsApp::to($offer->quoteRequest->phone_e164, $offer->body) : '#';
    }

    /** What happens after "send": "now" in the open chat, a "notice" with a button, or a "person" sends it. */
    private static function how(QuoteRequest $quote): string
    {
        $chat = WhatsAppConversation::withClient($quote->phone_e164);

        return match (true) {
            $chat === null => 'person',
            $chat->isWindowOpen() => 'now',
            default => 'notice',
        };
    }

    /** The language of their chat, or of their request. */
    private static function language(QuoteRequest $quote): string
    {
        $chat = WhatsAppConversation::withClient($quote->phone_e164);

        return $chat ? Language::of($chat) : $quote->locale;
    }

    /** @return array<string, mixed> those of the last price, or what the client asked for */
    private static function terms(QuoteRequest $quote): array
    {
        $last = $quote->latestOffer;
        $days = now((string) config('sarh.display_timezone'))->addDays(self::DAYS)->toDateString();

        return $last ? [...$last->only(['currency', 'incoterm', 'place', 'payment_terms', 'note']), 'price_per_ton' => self::plain($last->price_per_ton), 'quantity_mt' => self::plain($last->quantity_mt), 'valid_until' => $days] : [
            'currency' => 'USD', 'quantity_mt' => self::plain((string) $quote->quantity_mt), 'valid_until' => $days,
            'incoterm' => $quote->incoterm, 'payment_terms' => $quote->payment_terms,
            'place' => $quote->destination_port ?: ($quote->city ?: ($quote->namesDeliveryCountry() ? $quote->countryName($quote->locale) : null)),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function clean(array $data): array
    {
        return [...$data, 'price_per_ton' => self::decimal($data['price_per_ton'] ?? ''), 'quantity_mt' => self::decimal($data['quantity_mt'] ?? '')];
    }

    /** @return array<string, mixed> for filament.forms.message-preview */
    private static function preview(QuoteRequest $quote, Get $get): array
    {
        $language = self::language($quote);
        $terms = collect(['currency', 'incoterm', 'place', 'payment_terms', 'note', 'price_per_ton', 'quantity_mt'])->mapWithKeys(fn (string $field): array => [$field => $get($field) ?: null])->all();

        try {
            $day = Carbon::parse((string) ($get('valid_until') ?: 'today'));
        } catch (Throwable) {
            $day = today();
        }

        $message = OfferMessage::text(SendOffer::draft($quote, [...self::clean($terms), 'currency' => $terms['currency'] ?? 'USD', 'valid_until' => $day], $language));

        return [
            'label' => __('quote.admin.offer.preview', ['language' => Language::ALL[$language][0] ?? $language]), 'message' => $message, 'locale' => $language,
            'dir' => in_array($language, ['ar', 'ckb'], true) ? 'rtl' : 'ltr', 'length' => mb_strlen($message), 'max' => OfferMessage::MAX_LENGTH,
        ];
    }

    /** Arabic digits and commas are fine. */
    private static function amount(string $name): TextInput
    {
        return TextInput::make($name)->required()->live(onBlur: true)->extraInputAttributes(['dir' => 'ltr', 'inputmode' => 'decimal'])
            ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                if (! preg_match('/^\d{1,9}(\.\d{1,2})?$/', Digits::number((string) $value)) || bccomp(self::decimal($value), '0', 2) <= 0) {
                    $fail(__('driver.errors.check'));
                }
            });
    }

    /** @return numeric-string */
    private static function decimal(mixed $typed): string
    {
        $value = Digits::number((string) $typed);

        return preg_match('/^\d{1,9}(\.\d+)?$/', $value) && is_numeric($value) ? bcadd($value, '0', 2) : '0.00';
    }

    /** "430.00" as people type it: "430". */
    private static function plain(string $amount): string
    {
        return str_contains($amount, '.') ? rtrim(rtrim($amount, '0'), '.') : $amount;
    }
}
