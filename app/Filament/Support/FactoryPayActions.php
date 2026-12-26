<?php

namespace App\Filament\Support;

use App\Enums\PaymentMethod;
use App\Models\FactoryPayment;
use App\Models\Shipment;
use App\Models\Site;
use App\Models\User;
use App\Shipments\Pay\FactoryAccount;
use App\Shipments\Pay\FactoryPrice;
use App\Shipments\Pay\PayFactory;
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
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/** What we owe a factory: the price on a shipment's page, and payments on the factory's account. */
final class FactoryPayActions
{
    public static function price(): Action
    {
        return Action::make('factory_price')->label(__('factory_pay.actions.price'))->icon(Heroicon::OutlinedPencilSquare)->color('gray')->authorize('update')->modalWidth('md')
            ->fillForm(fn (Shipment $record): array => [
                'factory_rate' => $record->factory_rate === null ? null : str_replace(',', '', Money::number($record->factory_rate)), 'less' => $record->factory_less_kg ?: null,
            ])
            ->schema([
                LogisticsFields::factoryRate()->required(),
                TextInput::make('less')->label(__('factory_pay.fields.less'))->helperText(__('factory_pay.hints.less'))->extraInputAttributes(['dir' => 'ltr', 'inputmode' => 'numeric'])
                    ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                        if (filled($value) && ! preg_match('/^\d{1,6}$/', Digits::number((string) $value))) {
                            $fail(__('factory_pay.errors.less'));
                        }
                    }),
            ])
            ->action(fn (Shipment $record, array $data, FactoryPrice $price) => Attempt::run(
                fn () => $price($record, bcadd($data['factory_rate'], '0', 2), (int) Digits::number((string) ($data['less'] ?? '')), self::by()), __('shipments.actions.done'),
            ))
            ->after(fn (Shipment $record) => $record->refresh());
    }

    public static function pay(): Action
    {
        $tz = (string) config('sarh.display_timezone');

        return Action::make('factory_pay')->label(__('factory_pay.actions.pay'))->icon(Heroicon::OutlinedBanknotes)->color('success')->authorize('create', FactoryPayment::class)->modalWidth('md')
            ->modalDescription(fn (Site $record): string => __('factory_pay.fields.left').': '.self::left(FactoryAccount::of($record)).'. '.__('factory_pay.hints.pay'))
            ->fillForm(fn (): array => ['key' => (string) Str::uuid(), 'method' => PaymentMethod::Transfer->value, 'paid_on' => now($tz)->toDateString()])
            ->schema([
                // Makes a form sent twice one payment.
                Hidden::make('key'),
                PayActions::amount('amount')->label(__('pay.fields.amount'))->suffix('USD'),
                Select::make('method')->label(__('pay.fields.method'))->options(PaymentMethod::class)->required()->selectablePlaceholder(false),
                DatePicker::make('paid_on')->label(__('pay.fields.paid_on'))->required()->maxDate(fn () => now($tz)->endOfDay()),
                TextInput::make('reference')->label(__('pay.fields.reference'))->maxLength(120),
                Textarea::make('note')->label(__('pay.fields.note'))->rows(2)->maxLength(500),
            ])
            ->action(fn (Site $record, array $data, PayFactory $pay) => Attempt::run(fn () => $pay(
                $record, PayActions::decimal($data['amount']), $data['method'] instanceof PaymentMethod ? $data['method'] : PaymentMethod::from($data['method']),
                Carbon::parse($data['paid_on']), self::by($data['key']), $data['reference'] ?? null, $data['note'] ?? null,
            ), __('pay.actions.paid')));
    }

    public static function void(): Action
    {
        return Action::make('void')->label(__('factory_pay.actions.void'))->icon(Heroicon::OutlinedNoSymbol)->color('danger')->authorize('update')->modalWidth('md')
            ->visible(fn (FactoryPayment $record): bool => ! $record->isVoid())
            ->modalDescription(__('pay.actions.void_text'))
            ->schema([Textarea::make('reason')->label(__('pay.fields.reason'))->required()->rows(2)->maxLength(500)])
            ->action(fn (FactoryPayment $record, array $data, PayFactory $pay) => Attempt::run(fn () => $pay->void($record, self::by(), $data['reason']), __('pay.actions.voided')));
    }

    /** "1,250 USD", or that we paid ahead. */
    public static function left(FactoryAccount $account): string
    {
        $left = $account->left();

        return bccomp($left, '0', 2) < 0 ? __('factory_pay.fields.ahead').' '.Money::text(bcsub('0', $left, 2), 'USD') : Money::text($left, 'USD');
    }

    private static function by(?string $key = null): Origin
    {
        /** @var User $staff */
        $staff = auth()->user();

        return Origin::staff($staff, $key ? "admin:{$staff->id}:{$key}" : null);
    }
}
