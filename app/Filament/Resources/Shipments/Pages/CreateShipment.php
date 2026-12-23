<?php

namespace App\Filament\Resources\Shipments\Pages;

use App\Filament\Resources\Shipments\ShipmentResource;
use App\Models\Driver;
use App\Models\User;
use App\Shipments\StartShipment;
use App\Support\Origin;
use App\Support\Refused;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

class CreateShipment extends CreateRecord
{
    protected static string $resource = ShipmentResource::class;

    protected static bool $canCreateAnother = false;

    protected function handleRecordCreation(array $data): Model
    {
        /** @var User $staff */
        $staff = auth()->user();

        try {
            return app(StartShipment::class)->plan($data, Driver::query()->with('user')->find($data['driver_id'] ?? null), Origin::staff($staff));
        } catch (Refused $refused) {
            Notification::make()->title($refused->forStaff())->danger()->send();

            throw new Halt;
        }
    }

    protected function getRedirectUrl(): string
    {
        return ShipmentResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
