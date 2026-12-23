<?php

namespace App\Filament\Resources\Loads\Pages;

use App\Filament\Resources\Loads\LoadResource;
use App\Models\Order;
use Filament\Resources\Pages\CreateRecord;

/** A new load is a draft: "Announce" on its page shows it to drivers. */
class CreateLoad extends CreateRecord
{
    protected static string $resource = LoadResource::class;

    protected static bool $canCreateAnother = false;

    /** From an order's page (?order=12), its product, destination and what is left to move. */
    protected function fillForm(): void
    {
        parent::fillForm();

        if ($order = Order::query()->find(request()->integer('order'))) {
            $this->form->fill([...$this->form->getRawState(), 'order_id' => $order->id, ...LoadResource::fromOrder($order)]);
        }
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return [...$data, 'created_by' => auth()->id()];
    }

    protected function getRedirectUrl(): string
    {
        return LoadResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
