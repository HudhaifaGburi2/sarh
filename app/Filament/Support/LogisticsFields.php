<?php

namespace App\Filament\Support;

use App\Enums\DriverStatus;
use App\Enums\OrderStatus;
use App\Enums\SiteType;
use App\Enums\TruckBody;
use App\Filament\Resources\Orders\OrderResource;
use App\Models\Driver;
use App\Models\Load;
use App\Models\Order;
use App\Models\Product;
use App\Models\QuoteRequest;
use App\Models\Shipment;
use App\Models\Site;
use App\Orders\ContractFactory;
use App\Orders\ContractNumber;
use App\Support\Countries;
use App\Support\Digits;
use App\Support\Money;
use App\Support\Phone;
use App\Support\Weight;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/** Fields shared by the orders, loads and shipments forms. */
final class LogisticsFields
{
    /** What drivers are paid in. */
    public const CURRENCIES = ['USD' => 'USD', 'IQD' => 'IQD'];

    public static function product(string $name = 'product_id'): Select
    {
        return Select::make($name)->label(__('loads.fields.product'))->searchable()
            // A truck for an order carries what the contract is about.
            ->rule(fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                $order = filled($get('order_id')) ? Order::query()->find($get('order_id')) : null;
                if ($order && $order->product_id !== (int) $value) {
                    $fail(__('loads.errors.order_product', ['product' => $order->product->localized('name')->text]));
                }
            })
            ->options(fn (?Model $record): array => self::productNames(self::kept($record, $name)));
    }

    /** @return array<int, string> */
    public static function productNames(?int $kept = null): array
    {
        return Product::query()->withTrashed()->where(fn (Builder $any) => $any->whereNull('deleted_at')->orWhere('id', $kept))->ordered()->get()
            ->mapWithKeys(fn (Product $product): array => [$product->id => $product->localized('name')->text])->all();
    }

    /**
     * Open orders, with their contract. Trucks are not sent for one that is over; a record keeps the one it has.
     *
     * @return array<int, string>
     */
    public static function orders(?int $kept = null): array
    {
        return Order::query()->with(['merchant', 'product'])->where(fn (Builder $any) => $any->whereIn('status', OrderStatus::open())->orWhere('id', $kept))
            ->when($kept, fn (Builder $orders, int $its) => $orders->orderByRaw('id = ? DESC', [$its]))->latest('id')->limit(200)->get()
            ->mapWithKeys(fn (Order $order): array => [$order->id => OrderResource::label($order)])->all();
    }

    /** @param Closure(Get, ?Model): array{int|null, QuoteRequest|null, Order|null} $of the merchant, and the request or the order it is for */
    public static function contract(Closure $of): TextInput
    {
        return TextInput::make('contract_reference')->label(__('loads.fields.contract_reference'))->helperText(__('loads.hints.contract'))->maxLength(40)->extraInputAttributes(['dir' => 'ltr'])
            ->rule(fn (Get $get, ?Model $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get, $record, $of): void {
                [$merchant, $quote, $order] = $of($get, $record);
                $problem = ContractNumber::problem((string) $value, $merchant, $quote, $order)
                    // The field of a factory that is fixed is closed, so this is said here.
                    ?? ($order?->loading_site_id && ContractFactory::isFixed($order) ? ContractFactory::problem($order->loading_site_id, (string) $value, $order) : null);

                if ($problem) {
                    $fail($problem);
                }
            })
            ->dehydrateStateUsing(fn (?string $state): ?string => ContractNumber::clean($state))
            // Another order of the contract says where it is loaded.
            ->live(onBlur: true)->afterStateUpdated(function (Get $get, Set $set, ?string $state): void {
                if (blank($get('loading_site_id')) && ($factory = ContractFactory::ofContract($state))) {
                    $set('loading_site_id', $factory->id);
                }
            });
    }

    /** The factory of an order, which is that of its contract. Those that supply the product come first (ADR 0031): its field is live. */
    public static function factory(): Select
    {
        return self::site('loading_site_id', __('loads.fields.factory'), type: SiteType::Manufacturer)->helperText(__('loads.hints.factory'))
            ->options(fn (Get $get, ?Model $record): array => self::factories((int) $get('product_id'), self::kept($record, 'loading_site_id')))
            ->live()
            ->rule(fn (Get $get, ?Model $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get, $record): void {
                if ($problem = ContractFactory::problem((int) $value, (string) $get('contract_reference'), $record instanceof Order ? $record : null)) {
                    $fail($problem);
                }
            })
            // An order from before this rule may still be saved without one.
            ->required(fn (Get $get, ?Model $record): bool => filled($get('contract_reference')) && ! ($record instanceof Order && $record->loading_site_id === null && $record->contract_reference === $get('contract_reference')))
            ->validationMessages(['required' => __('loads.errors.factory_needed')]);
    }

    /** @return array<int|string, string|array<int, string>> under two headings, once there is a product */
    private static function factories(int $product, ?int $kept): array
    {
        $sites = Site::query()->withTrashed()->with('products')->where(fn (Builder $any) => $any
            ->where(fn (Builder $open) => $open->whereNull('deleted_at')->where('type', SiteType::Manufacturer)->usable())->orWhere('id', $kept))->orderBy('name')->get();
        [$these, $rest] = $sites->partition(fn (Site $site): bool => $site->products->contains($product));
        $labels = fn (Collection $of): array => $of->mapWithKeys(fn (Site $site): array => [$site->id => self::siteLabel($site)])->all();

        return $these->isEmpty() ? $labels($sites) : array_filter([__('register.admin.these') => $labels($these), __('register.admin.rest') => $labels($rest)]);
    }

    /** What to know of a factory before trucks are sent to it. */
    public static function siteFacts(?Site $site): string
    {
        if ($site === null) {
            return '';
        }

        return implode(' · ', array_filter([
            $site->trucks_per_day ? __('register.admin.per_day', ['count' => $site->trucks_per_day]) : null,
            ...array_map(fn (string $body): ?string => TruckBody::tryFrom($body)?->getLabel(), $site->truck_bodies ?? []),
            $site->loading_hours,
            $site->mapUrl() === null ? __('register.admin.no_place') : null,
        ]));
    }

    /** Where a load or a truck is loaded: at the factory of its order, when it has one. */
    public static function loadingSite(): Select
    {
        return self::site('loading_site_id', __('loads.fields.loading_site'))
            ->rule(fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                $order = filled($get('order_id')) ? Order::query()->find($get('order_id')) : null;
                $factory = $order ? ContractFactory::of($order) : null;
                if ($factory && $factory->id !== (int) $value) {
                    $fail(__('loads.errors.factory_order', ['site' => self::siteLabel($factory)]));
                }
            });
    }

    /** The same under a field, in the colour of a warning. */
    public static function warnTooMany(mixed $order, ?int $trucks, ?int $perTruck): ?Text
    {
        $tooMany = self::tooMany($order, $trucks, $perTruck);

        return $tooMany === null ? null : Text::make($tooMany)->color('danger');
    }

    /** "Two trucks too many" for an order, or null when it needs them. */
    public static function tooMany(mixed $order, ?int $trucks, ?int $perTruck, int $counted = 0): ?string
    {
        $order = $order instanceof Order ? $order : (filled($order) ? Order::query()->find($order) : null);

        if (! $order || ! $trucks || ! $perTruck) {
            return null;
        }

        $extra = $order->trucksTooMany($trucks * $perTruck - $counted, $perTruck);

        return $extra > 0 ? trans_choice('loads.hints.too_many', $extra, ['count' => $extra, 'left' => Weight::label(max(0, $order->leftKg() + $counted)), 'total' => Weight::label($order->quantity_kg)]) : null;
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
            ->options(fn (?Model $record): array => Site::query()->withTrashed()->where(fn (Builder $any) => $any->where(fn (Builder $open) => $open->whereNull('deleted_at')->usable())->orWhere('id', self::kept($record, $name)))
                ->when($countries, fn ($sites) => $sites->whereIn('country_iso3', $countries))
                ->when($type, fn ($sites) => $sites->where(fn (Builder $any) => $any->where('type', $type)->orWhere('id', self::kept($record, $name))))->orderBy('name')->get()
                ->mapWithKeys(fn (Site $site): array => [$site->id => self::siteLabel($site)])->all());
    }

    /** What an order, a load or a shipment has stays in its form after it was deleted; otherwise nothing in that form could be saved. */
    private static function kept(?Model $record, string $name): ?int
    {
        return $record instanceof Order || $record instanceof Load || $record instanceof Shipment ? $record->getRawOriginal($name) : null;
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

    /** @return list<TextInput|Select> one amount for the trip, or a price for each ton that the factory's scale shows */
    public static function fee(): array
    {
        $oursToPay = fn (Get $get): bool => blank($get('order_id')) || ! Order::query()->find($get('order_id'))?->bringsTrucks();

        $by = fn (Get $get, string $way): bool => $oursToPay($get) && $get('pay_by') === $way;

        return [
            self::payBy(fn (?Model $record): string => $record && $record->getAttribute('driver_rate') === null && $record->getAttribute('driver_fee') !== null ? 'trip' : 'ton')->visible($oursToPay),
            Select::make('driver_fee_currency')->label(__('loads.fields.currency'))->options(self::CURRENCIES)->default('USD')->visible($oursToPay)->required()->selectablePlaceholder(false),
            self::price('driver_rate', 100000)->label(__('loads.fields.driver_rate'))->helperText(__('loads.hints.driver_rate'))->visible(fn (Get $get): bool => $by($get, 'ton'))
                // Chosen the other way, or for a trader's own trucks, the price for a ton goes.
                ->dehydratedWhenHidden()->dehydrateStateUsing(fn (Get $get, mixed $state): ?string => $by($get, 'ton') ? self::typed($state) : null),
            self::price('driver_fee', 100000000)->label(__('loads.fields.driver_fee'))->helperText(__('loads.hints.driver_fee'))->visible(fn (Get $get): bool => $by($get, 'trip'))
                ->dehydratedWhenHidden()->dehydrateStateUsing(fn (Get $get, mixed $state): ?string => $by($get, 'trip') ? self::typed($state) : null),
        ];
    }

    /** What the factory takes for a ton, in dollars. */
    public static function factoryRate(): TextInput
    {
        return self::price('factory_rate', 100000)->label(__('factory_pay.fields.rate'))->helperText(__('factory_pay.hints.rate'))->suffix('USD')->dehydrateStateUsing(fn (mixed $state): ?string => self::typed($state));
    }

    public static function payBy(Closure $current): Select
    {
        return Select::make('pay_by')->label(__('loads.fields.pay_by'))->options(['ton' => __('loads.pay_by.ton'), 'trip' => __('loads.pay_by.trip')])
            ->formatStateUsing($current)->live()->required()->selectablePlaceholder(false)->dehydrated(false);
    }

    /** As typed anywhere else: Arabic digits are fine, "1.250" is not taken for one dollar and a quarter. */
    private static function price(string $name, int $most): TextInput
    {
        return TextInput::make($name)->extraInputAttributes(['dir' => 'ltr', 'inputmode' => 'decimal'])
            ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail) use ($most): void {
                $price = Digits::number((string) $value);
                if (filled($value) && (! preg_match('/^\d{1,9}(\.\d{1,2})?$/', $price) || (float) $price > $most)) {
                    $fail(__('driver.errors.check'));
                }
            });
    }

    private static function typed(mixed $value): ?string
    {
        return filled($value) ? Digits::number((string) $value) : null;
    }

    /** "1,250 USD". */
    public static function money(string|float|null $amount, string $currency): ?string
    {
        return $amount === null ? null : Money::text($amount, $currency);
    }
}
