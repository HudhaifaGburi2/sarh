<?php

namespace App\Filament\Resources\CustomsClearances\Pages;

use App\Filament\Resources\CustomsClearances\CustomsClearanceResource;
use App\Filament\Support\CustomsActions;
use App\Models\CustomsClearance;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Database\Eloquent\Model;

/** @property CustomsClearance $record */
class ViewCustomsClearance extends ViewRecord
{
    protected static string $resource = CustomsClearanceResource::class;

    public function getTitle(): string
    {
        return __('customs.sections.title', ['tracking' => $this->record->shipment->tracking_no]);
    }

    protected function getHeaderActions(): array
    {
        return CustomsActions::steps();
    }

    public function removeAction(): Action
    {
        return CustomsActions::remove()->record($this->record);
    }

    /** A page of papers reads a lot, and reads it again after each press of a button. */
    protected function resolveRecord(int|string $key): Model
    {
        return parent::resolveRecord($key)->load(CustomsClearanceResource::relations());
    }

    public function hydrateRecord(): void
    {
        $this->record->load(CustomsClearanceResource::relations());
    }
}
