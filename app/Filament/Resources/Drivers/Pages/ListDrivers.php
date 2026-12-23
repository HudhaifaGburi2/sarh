<?php

namespace App\Filament\Resources\Drivers\Pages;

use App\Filament\Resources\Drivers\DriverResource;
use App\Filament\Support\PhoneInput;
use App\Models\Driver;
use App\Models\User;
use App\Support\Phone;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;

class ListDrivers extends ListRecords
{
    protected static string $resource = DriverResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('add')
                ->label(__('logistics.actions.add_driver'))->icon(Heroicon::OutlinedPlus)
                ->modalDescription(__('logistics.actions.add_driver_hint'))->modalWidth('md')
                ->authorize(fn (): bool => DriverResource::canCreate())
                ->schema([
                    TextInput::make('full_name')->label(__('logistics.fields.full_name'))->required()->maxLength(190),
                    PhoneInput::make('phone')->label(__('logistics.fields.phone'))->required()
                        ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                            // A merchant may also drive; staff and existing drivers may not be added again.
                            $user = User::query()->where('phone_e164', Phone::e164((string) $value))->first();
                            if ($user && (! $user->isPhoneUser() || $user->driver()->exists())) {
                                $fail(__('logistics.errors.phone_used'));
                            }
                        }),
                ])
                ->action(function (array $data): void {
                    $driver = DB::transaction(function () use ($data): Driver {
                        $user = User::query()->firstOrCreate(['phone_e164' => $data['phone']], ['name' => $data['full_name'], 'locale' => 'ar']);

                        return Driver::query()->create(['user_id' => $user->id, 'full_name' => $data['full_name']]);
                    });

                    $this->redirect(DriverResource::getUrl('edit', ['record' => $driver]));
                }),
        ];
    }
}
