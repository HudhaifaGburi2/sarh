<?php

namespace App\Filament\Support;

use App\Drivers\DriverSheet;
use App\Enums\ShipmentStatus;
use App\Models\Driver;
use App\Models\Load;
use App\Models\Order;
use App\Models\Shipment;
use App\Models\User;
use App\Support\Locales;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** "Drivers' file for the factory": on a load, on an order, and for any drivers ticked in the list. */
final class DriverSheetActions
{
    /** More empty rows than this are counted, not named. */
    private const GAPS_NAMED = 3;

    /** The drivers with a truck on this load or order. Those who have not loaded yet are ticked. */
    public static function forTrips(): Action
    {
        return Action::make('driver_sheet')->label(__('driver_sheet.action'))->icon(Heroicon::OutlinedTableCells)->color('gray')
            ->visible(fn (): bool => self::may())
            ->disabled(fn (Load|Order $record): bool => ! self::query($record)->exists())
            ->tooltip(fn (Load|Order $record): ?string => ! self::query($record)->exists() ? __('driver_sheet.none') : null)
            ->modalDescription(__('driver_sheet.text'))->modalWidth('3xl')->modalSubmitActionLabel(__('driver_sheet.download'))
            ->fillForm(fn (Load|Order $record): array => [
                'company' => ($record instanceof Load ? $record->order : $record)?->merchant->name,
                'drivers' => self::trips($record)->filter(fn (Shipment $trip): bool => $trip->status->isBeforeLoading())->pluck('driver_id')->all(),
                'columns' => DriverSheet::FORM,
            ])
            ->schema(function (Load|Order $record): array {
                $trips = self::trips($record);

                return [
                    self::company(),
                    CheckboxList::make('drivers')->label(__('driver_sheet.drivers'))->required()->bulkToggleable()->columns(['default' => 1, 'sm' => 2])
                        ->options($trips->mapWithKeys(fn (Shipment $trip): array => [$trip->driver_id => "{$trip->driver?->full_name} · \u{2066}{$trip->plate}\u{2069}"])->all())
                        ->descriptions($trips->mapWithKeys(fn (Shipment $trip): array => [$trip->driver_id => self::about($trip)])->filter()->all()),
                    self::columns(),
                ];
            })
            // Read again: the ticks come from the browser, and only this load's drivers may be in its file.
            ->action(fn (Load|Order $record, array $data): StreamedResponse => self::download(self::trips($record)->pluck('driver_id')->intersect($data['drivers'])->all(), $data));
    }

    public static function forDrivers(): BulkAction
    {
        return BulkAction::make('driver_sheet')->label(__('driver_sheet.action'))->icon(Heroicon::OutlinedTableCells)
            ->visible(fn (): bool => self::may())
            ->modalDescription(__('driver_sheet.text'))->modalWidth('3xl')->modalSubmitActionLabel(__('driver_sheet.download'))
            ->fillForm(['columns' => DriverSheet::FORM])
            ->schema([self::company(), self::columns()])
            ->action(fn (Collection $records, array $data): StreamedResponse => self::download($records->modelKeys(), $data))
            ->deselectRecordsAfterCompletion();
    }

    private static function company(): TextInput
    {
        return TextInput::make('company')->label(__('driver_sheet.columns.company'))->helperText(__('driver_sheet.company_hint'))->required()->maxLength(190);
    }

    private static function columns(): CheckboxList
    {
        return CheckboxList::make('columns')->label(__('driver_sheet.fields'))->options(DriverSheet::columns())->required()->bulkToggleable()->columns(['default' => 1, 'sm' => 2, 'lg' => 3]);
    }

    /** What to know before the file goes out: rows that are empty, or a truck that has its load already. */
    private static function about(Shipment $trip): ?string
    {
        $gaps = $trip->driver ? DriverSheet::gaps($trip->driver) : [];
        $names = implode(Locales::listSeparator(app()->getLocale()), array_map(fn (string $column): string => __("driver_sheet.columns.{$column}"), array_slice($gaps, 0, self::GAPS_NAMED)));

        return implode(' · ', array_filter([
            $trip->status->isBeforeLoading() ? null : __('driver_sheet.loaded'),
            match (true) {
                $gaps === [] => null,
                count($gaps) > self::GAPS_NAMED => __('driver_sheet.gaps_more', ['names' => $names, 'count' => count($gaps) - self::GAPS_NAMED]),
                default => __('driver_sheet.gaps', ['names' => $names]),
            },
        ])) ?: null;
    }

    /** @return HasMany<Shipment, Load>|HasMany<Shipment, Order> */
    private static function query(Load|Order $record): HasMany
    {
        return $record->shipments()->whereNotNull('driver_id')->where('status', '!=', ShipmentStatus::Cancelled);
    }

    /** @return Collection<int, Shipment> one for each driver: the trip that has not loaded yet, else the last one */
    private static function trips(Load|Order $record): Collection
    {
        return self::query($record)->with(['driver.vehicle', 'driver.privateDetails', 'driver.user', 'driver.organization'])->orderByDesc('id')->get()
            ->sortBy(fn (Shipment $trip): bool => ! $trip->status->isBeforeLoading())->unique('driver_id')->sortBy('id')->values();
    }

    /**
     * @param  array<int, int>  $drivers
     * @param  array<string, mixed>  $data
     */
    private static function download(array $drivers, array $data): StreamedResponse
    {
        /** @var User $staff */
        $staff = auth()->user();

        return DriverSheet::download(Driver::query()->whereKey($drivers)->orderBy('full_name')->orderBy('id')->get(), $data['columns'], $data['company'], $staff);
    }

    public static function may(): bool
    {
        return auth()->user()?->can('drivers.private') ?? false;
    }
}
