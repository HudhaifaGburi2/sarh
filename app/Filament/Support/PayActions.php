<?php

namespace App\Filament\Support;

use App\Enums\PaymentMethod;
use App\Enums\ShipmentStatus;
use App\Models\Driver;
use App\Models\DriverPayment;
use App\Models\DriverPrivateDetail;
use App\Models\Shipment;
use App\Models\User;
use App\Shipments\Pay\ChangeFee;
use App\Shipments\Pay\PayDriver;
use App\Shipments\Pay\VoidPayment;
use App\Support\Digits;
use App\Support\Money;
use App\Support\Origin;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/** The driver's pay on a shipment's page. */
final class PayActions
{
    /** An account that changed in these days is worth a call before money goes to it. */
    private const FRESH_DAYS = 14;

    /** @return list<Action> */
    public static function all(): array
    {
        return [self::pay(), self::fee(), self::void()];
    }

    private static function pay(): Action
    {
        $tz = (string) config('sarh.display_timezone');

        return self::button('pay', Heroicon::OutlinedBanknotes, 'success')
            ->visible(fn (Shipment $record): bool => $record->driver_id !== null && bccomp($record->unpaid(), '0', 2) > 0)
            ->modalDescription(fn (Shipment $record): string => implode(' ', array_filter([
                __('pay.fields.left').': '.Money::text($record->owed(), $record->driver_fee_currency).'.',
                $record->carrier ? __('pay.hints.company', ['company' => $record->carrier->name]) : null,
                $record->isDelivered() || $record->status === ShipmentStatus::Cancelled ? null : __('pay.hints.advance'),
                $record->isFeeEstimated() ? __('pay.hints.estimate') : null,
                self::wish($record),
            ])))
            ->mountUsing(function (Shipment $record, Schema $schema): void {
                $schema->fill([
                    'key' => (string) Str::uuid(), 'currency' => $record->driver_fee_currency, 'amount' => bccomp($record->owed(), '0', 2) > 0 ? str_replace(',', '', Money::number($record->owed())) : null, 'method' => (self::wantsPay($record)->pay_method ?? PaymentMethod::Cash)->value,
                    'paid_on' => now((string) config('sarh.display_timezone'))->toDateString(), 'account' => self::account($record),
                ]);

                if (self::showsAccount($record)) {
                    activity('drivers')->performedOn($record->driver)->causedBy(auth()->user())->event('viewed_pay_account')->withProperties(['trip' => $record->tracking_no])->log('viewed_pay_account');
                }
            })
            ->schema([
                // Makes a form sent twice one payment.
                Hidden::make('key'),
                Hidden::make('currency'),
                TextInput::make('account')->label(__('logistics.fields.pay_account'))->readOnly()->dehydrated(false)->copyable()
                    ->visible(fn (Shipment $record): bool => self::account($record) !== null)
                    ->belowContent(fn (Shipment $record): ?Text => ($warning = self::changed($record)) ? Text::make($warning)->color('danger')->weight(FontWeight::SemiBold) : null),
                self::amount('amount')->label(fn (Shipment $record): string => __('pay.fields.amount').' ('.$record->driver_fee_currency.')'),
                Select::make('method')->label(__('pay.fields.method'))->options(PaymentMethod::class)->required()->selectablePlaceholder(false),
                DatePicker::make('paid_on')->label(__('pay.fields.paid_on'))->required()->maxDate(fn () => now($tz)->endOfDay()),
                TextInput::make('reference')->label(__('pay.fields.reference'))->maxLength(120),
                Textarea::make('note')->label(__('pay.fields.note'))->rows(2)->maxLength(500),
            ])
            ->action(fn (Shipment $record, array $data, PayDriver $pay) => Attempt::run(fn () => $pay(
                $record, self::decimal($data['amount']), $data['method'] instanceof PaymentMethod ? $data['method'] : PaymentMethod::from($data['method']),
                Carbon::parse($data['paid_on']), self::by($data['key']), $data['reference'] ?? null, $data['note'] ?? null, $data['currency'],
            ), __('pay.actions.paid')));
    }

    /** The driver who is paid directly and said how; null for a company's driver. */
    private static function wantsPay(Shipment $trip): ?Driver
    {
        return $trip->carrier_id === null && $trip->driver?->pay_method ? $trip->driver : null;
    }

    private static function wish(Shipment $trip): ?string
    {
        return ($driver = self::wantsPay($trip)) ? __('pay.hints.wish', ['method' => $driver->pay_method?->getLabel()]) : null;
    }

    private static function showsAccount(Shipment $trip): bool
    {
        $driver = self::wantsPay($trip);

        return $driver !== null && filled($driver->privateDetails?->pay_account) && (auth()->user()?->can('viewPrivate', $driver) ?? false);
    }

    /** In full for who may see private details, and that is logged. Its end for the others. */
    private static function account(Shipment $trip): ?string
    {
        return self::showsAccount($trip) ? $trip->driver?->privateDetails?->pay_account : self::wantsPay($trip)?->privateDetails?->masked(DriverPrivateDetail::PAY);
    }

    /** Someone else with the phone could have changed it: a call settles it. */
    private static function changed(Shipment $trip): ?string
    {
        $at = self::wantsPay($trip)?->pay_changed_at;

        return $at?->gt(now()->subDays(self::FRESH_DAYS)) ? __('pay.hints.changed', ['date' => $at->copy()->setTimezone((string) config('sarh.display_timezone'))->format('Y-m-d')]) : null;
    }

    private static function fee(): Action
    {
        return self::button('fee', Heroicon::OutlinedPencilSquare)
            ->visible(fn (Shipment $record): bool => ! $record->order?->bringsTrucks())
            ->modalDescription(__('pay.actions.fee_text'))
            ->fillForm(fn (Shipment $record): array => [
                'fee' => ($fee = $record->driver_rate ?? $record->driver_fee) === null ? null : str_replace(',', '', Money::number($fee)), 'pay_by' => $record->driver_rate === null && $record->driver_fee !== null ? 'trip' : 'ton', 'currency' => $record->driver_fee_currency,
            ])
            ->schema([
                LogisticsFields::payBy(fn (?string $state): string => $state ?? 'ton')->dehydrated(),
                self::amount('fee')->label(fn (Get $get): string => __($get('pay_by') === 'ton' ? 'loads.fields.driver_rate' : 'pay.fields.fee')),
                Select::make('currency')->label(__('pay.fields.currency'))->options(LogisticsFields::CURRENCIES)->required()->selectablePlaceholder(false),
                Textarea::make('reason')->label(__('pay.fields.reason'))->required()->rows(2)->maxLength(300),
            ])
            ->action(fn (Shipment $record, array $data, ChangeFee $change) => Attempt::run(
                fn () => $change($record, self::decimal($data['fee']), $data['currency'], self::by(), $data['reason'], $data['pay_by'] === 'ton'), __('shipments.actions.done'),
            ));
    }

    private static function void(): Action
    {
        $counted = fn (Shipment $record): Builder => DriverPayment::query()->whereBelongsTo($record)->counted();

        return self::button('void', Heroicon::OutlinedNoSymbol, 'danger')
            ->visible(fn (Shipment $record): bool => bccomp($record->driver_paid, '0', 2) > 0)
            ->modalDescription(__('pay.actions.void_text'))
            ->schema([
                Select::make('payment')->label(__('pay.fields.payment'))->required()
                    ->options(fn (Shipment $record): array => $counted($record)->latest('id')->get()->mapWithKeys(fn (DriverPayment $payment): array => [$payment->id => self::label($payment)])->all()),
                Textarea::make('reason')->label(__('pay.fields.reason'))->required()->rows(2)->maxLength(500),
            ])
            ->action(fn (Shipment $record, array $data, VoidPayment $void) => Attempt::run(
                fn () => $void($counted($record)->findOrFail($data['payment']), self::by(), $data['reason']), __('pay.actions.voided'),
            ));
    }

    public static function label(DriverPayment $payment): string
    {
        return implode(' · ', array_filter([Money::text($payment->amount, $payment->currency), $payment->paid_on->format('Y-m-d'), $payment->method->getLabel(), $payment->reference]));
    }

    /** Arabic digits and commas are fine. */
    public static function amount(string $name): TextInput
    {
        return TextInput::make($name)->required()->extraInputAttributes(['dir' => 'ltr', 'inputmode' => 'decimal'])
            ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                if (! preg_match('/^\d{1,9}(\.\d{1,2})?$/', Digits::number((string) $value)) || bccomp(self::decimal($value), '0', 2) <= 0) {
                    $fail(__('driver.errors.check'));
                }
            });
    }

    /** @return numeric-string */
    public static function decimal(mixed $typed): string
    {
        $value = Digits::number((string) $typed);

        return is_numeric($value) ? bcadd($value, '0', 2) : '0.00';
    }

    private static function by(?string $key = null): Origin
    {
        /** @var User $staff */
        $staff = auth()->user();

        return Origin::staff($staff, $key ? "admin:{$staff->id}:{$key}" : null);
    }

    private static function button(string $name, Heroicon $icon, string $color = 'gray'): Action
    {
        return Action::make("pay_{$name}")->label(__("pay.actions.{$name}"))->icon($icon)->color($color)->authorize('update')->modalWidth('md')
            ->after(fn (Shipment $record) => $record->refresh());
    }
}
