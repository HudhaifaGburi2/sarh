<?php

namespace App\Filament\Support;

use App\Enums\DriverStatus;
use App\Enums\SiteType;
use App\Models\Driver;
use App\Models\Load;
use App\Models\Order;
use App\Models\Product;
use App\Models\Shipment;
use App\Models\Site;
use App\Support\Countries;
use App\Support\Money;
use App\Support\Phone;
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
            ->options(fn (?Model $record): array => self::choices(Product::query(), $record, $name)->ordered()->get()->mapWithKeys(fn (Product $product): array => [$product->id => $product->localized('name')->text])->all());
    }

    /**
     * What can be chosen, and what the order, load or shipment already has although it was deleted
     * since: without it the form could not be saved any more.
     *
     * @template TModel of Product|Site
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    private static function choices(Builder $query, ?Model $record, string $name): Builder
    {
        $current = $record instanceof Order || $record instanceof Load || $record instanceof Shipment ? $record->getRawOriginal($name) : null;

        return $current === null ? $query : $query->withTrashed()->where(fn (Builder $any) => $any->whereNull('deleted_at')->orWhere('id', $current));
    }

    /** The products a driver carries or a site has. The relationship itself could be searched by slug only. */
    public static function products(): Select
    {
        $label = fn (Product $product): string => $product->localized('name')->text;

        return Select::make('products')->label(__('logistics.fields.products'))->relationship('products', 'slug')->multiple()->preload()
            ->getOptionLabelFromRecordUsing($label)
            ->getSearchResultsUsing(fn (string $search): array => Product::query()->ordered()->get()->mapWithKeys(fn (Product $product): array => [$product->id => $label($product)])
                ->filter(fn (string $name): bool => mb_stripos($name, trim($search)) !== false)->all());
    }

    /**
     * Places as "name · town, country".
     *
     * @param  list<string>|null  $countries
     */
    public static function site(string $name, string $label, ?array $countries = null, ?SiteType $type = null): Select
    {
        return Select::make($name)->label($label)->searchable()
            ->options(fn (?Model $record): array => self::choices(Site::query(), $record, $name)->when($countries, fn ($sites) => $sites->whereIn('country_iso3', $countries))
                ->when($type, fn ($sites) => $sites->where('type', $type))->orderBy('name')->get()
                ->mapWithKeys(fn (Site $site): array => [$site->id => self::siteLabel($site)])->all());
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
                    ->orWhereHas('user', fn ($user) => $user->where('phone_e164', 'like', Phone::pattern($search)))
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
            TextInput::make('driver_fee')->label(__('loads.fields.driver_fee'))->numeric()->minValue(0)->maxValue(100000000)->extraInputAttributes(['dir' => 'ltr'])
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
