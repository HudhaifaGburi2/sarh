<?php

namespace App\Filament\Resources\Loads\Pages;

use App\Customs\OpenClearance;
use App\Enums\ShipmentStatus;
use App\Filament\Resources\Loads\LoadResource;
use App\Filament\Support\SavesOnlyChanges;
use App\Loads\RunLoad;
use App\Models\Load;
use App\Models\Shipment;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

/** @property Load $record */
class EditLoad extends EditRecord
{
    use SavesOnlyChanges;

    protected static string $resource = LoadResource::class;

    protected function getHeaderActions(): array
    {
        return [ViewAction::make()];
    }

    /** The border was chosen after trucks had been taken: those that have none and are on this side of it get their file too. */
    protected function afterSave(): void
    {
        /** @var Load $load */
        $load = $this->getRecord();
        // Asked first: unscheduling saves the load again.
        $hasNewBorder = $load->border && $load->wasChanged('border_site_id');
        app(RunLoad::class)->unschedule($load);

        if ($hasNewBorder) {
            $load->shipments()->live()->whereNull('border_site_id')->with(['loadingSite', 'destination'])->get()
                ->reject(fn (Shipment $trip): bool => $trip->status->isAfter(ShipmentStatus::CustomsCleared) || ! $trip->crossesBorder())
                ->each(fn (Shipment $trip) => app(OpenClearance::class)($trip, $load->border, ViewLoad::by()));
        }
    }

    protected function getRedirectUrl(): string
    {
        return LoadResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
