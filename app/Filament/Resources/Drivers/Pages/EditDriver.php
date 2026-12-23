<?php

namespace App\Filament\Resources\Drivers\Pages;

use App\Enums\TruckOwnership;
use App\Filament\Resources\Drivers\DriverResource;
use App\Models\Driver;
use App\Models\DriverPrivateDetail;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

/** @property Driver $record */
class EditDriver extends EditRecord
{
    protected static string $resource = DriverResource::class;

    protected function getHeaderActions(): array
    {
        return [ViewAction::make()];
    }

    /** The saved ID numbers are not sent to the form; empty means "keep". */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        return [...$data, 'countries' => $this->record->destinations()];
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Driver $record */
        $record->update(Arr::except($data, ['private', 'countries']));
        $record->syncDestinations($data['countries'] ?? []);
        $record->user->update(['name' => $record->full_name]);

        $private = array_filter(Arr::only($data['private'] ?? [], DriverPrivateDetail::FIELDS), filled(...));

        // The number was given for the old way of being paid.
        if ($record->wasChanged('pay_method') && blank($private[DriverPrivateDetail::PAY] ?? null)) {
            $record->privateDetails()->update([DriverPrivateDetail::PAY => null]);
        }

        if ($private !== [] && auth()->user()?->can('viewPrivate', $record)) {
            $record->privateDetails()->updateOrCreate([], $private);
        }

        return $record;
    }

    /** A company's truck belongs to the company the driver works for. */
    protected function afterSave(): void
    {
        $vehicle = $this->record->refresh()->vehicle;
        $vehicle?->update(['organization_id' => $vehicle->ownership === TruckOwnership::Company ? $this->record->organization_id : null]);
    }

    protected function getRedirectUrl(): string
    {
        return DriverResource::getUrl('view', ['record' => $this->record]);
    }
}
