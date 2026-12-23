<?php

namespace App\Filament\Support;

use App\Enums\DriverStatus;
use App\Enums\SiteType;
use App\Models\Driver;
use App\Models\Load;
use App\Models\Order;
use App\Models\Product;
use App\Models\Site;
use App\Support\Countries;
use App\Support\Digits;
use App\Support\Money;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Fields shared by the orders, loads and shipments forms. */
final class LogisticsFields
{
    /** What drivers are paid in. */
    public const CURRENCIES = ['USD' => 'USD', 'IQD' => 'IQD'];

    public static function product(string $name = 'product_id'): Select
    {
        return Select::make($name)->label(__('loads.fields.product'))->searchable()
            ->options(fn (?Model $record): array => Product::query()->withTrashed()->where(fn (Builder $any) => $any->whereNull('deleted_at')->orWhere('id', self::kept($record, $name)))->ordered()->get()
                ->mapWithKeys(fn (Product $product): array => [$product->id => $product->localized('name')->text])->all());
    }

    /**
     * Places as "name · town, country".
     *
     * @param  list<string>|null  $countries
     */
    public static function site(string $name, string $label, ?array $countries = null, ?SiteType $type = null): Select
    {
        return Select::make($name)->label($label)->searchable()
            ->options(fn (?Model $record): array => Site::query()->withTrashed()->where(fn (Builder $any) => $any->whereNull('deleted_at')->orWhere('id', self::kept($record, $name)))
                ->when($countries, fn ($sites) => $sites->whereIn('country_iso3', $countries))
                ->when($type, fn ($sites) => $sites->where('type', $type))->orderBy('name')->get()
                ->mapWithKeys(fn (Site $site): array => [$site->id => self::siteLabel($site)])->all());
    }

    /** What an order or a load has stays in its form after it was deleted; otherwise nothing in that form could be saved. */
    private static function kept(?Model $record, string $name): ?int
    {
        return $record instanceof Order || $record instanceof Load ? $record->getAttribute($name) : null;
    }

    public static function siteLabel(Site $site): string
    {
        return $site->name.' · '.implode(app()->getLocale() === 'ar' ? '، ' : ', ', array_filter([$site->city, Countries::name($site->country_iso3)]));
    }

    /** Approved drivers, found by name, phone or plate. */
    public static function driver(string $name = 'driver_id'): Select
    {
        return Select::make($name)->label(__('loads.fields.driver'))->searchable()
            ->getSearchResultsUsing(fn (string $search): array => Driver::query()->with(['user', 'vehicle'])->where('status', DriverStatus::Approved)
                ->where(fn ($any) => $any->where('full_name', 'like', "%{$search}%")
                    ->orWhereHas('user', fn ($user) => $user->where('phone_e164', 'like', '%'.ltrim($search, '0+').'%'))
                    ->orWhereHas('vehicle', fn ($vehicle) => $vehicle->where('plate_number', 'like', "%{$search}%")))
                ->orderBy('full_name')->limit(30)->get()->mapWithKeys(fn (Driver $driver): array => [$driver->id => self::driverLabel($driver)])->all())
            ->getOptionLabelUsing(fn (mixed $value): ?string => ($driver = Driver::query()->with('vehicle')->find($value)) ? self::driverLabel($driver) : null);
    }

    public static function driverLabel(Driver $driver): string
    {
        return implode(' · ', array_filter([$driver->full_name, $driver->vehicle?->plate()]));
    }

    /** @return list<TextInput|Select> */
    public static function fee(): array
    {
        return [
            // As typed anywhere else: Arabic digits are fine, "1.250" is not taken for one dollar and a quarter.
            TextInput::make('driver_fee')->label(__('loads.fields.driver_fee'))->extraInputAttributes(['dir' => 'ltr', 'inputmode' => 'decimal'])
                ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                    $fee = Digits::number((string) $value);
                    if (filled($value) && (! preg_match('/^\d{1,9}(\.\d{1,2})?$/', $fee) || (float) $fee > 100000000)) {
                        $fail(__('driver.errors.check'));
                    }
                })
                ->dehydrateStateUsing(fn (string|int|float|null $state): ?string => filled($state) ? Digits::number((string) $state) : null)
                ->helperText(__('loads.hints.driver_fee')),
            Select::make('driver_fee_currency')->label(__('loads.fields.currency'))->options(self::CURRENCIES)->default('USD')->required()->selectablePlaceholder(false),
        ];
    }

    /** "1,250 USD". */
    public static function money(string|float|null $amount, string $currency): ?string
    {
        return $amount === null ? null : Money::text($amount, $currency);
    }
}
