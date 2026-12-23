<?php

namespace App\Listeners;

use App\Events\DriverSubmitted;
use App\Filament\Resources\Drivers\DriverResource;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Contracts\Queue\ShouldQueue;

/** Puts a driver waiting for approval in the notification tray of everyone who can approve. */
class NotifyStaffOfDriver implements ShouldQueue
{
    public function handle(DriverSubmitted $event): void
    {
        $staff = User::permission('logistics.manage')->get();

        if ($staff->isEmpty()) {
            return;
        }

        Notification::make()
            ->title(__('logistics.notify.title', ['name' => $event->driver->full_name], 'ar'))
            ->body((string) $event->driver->vehicle?->plate())
            ->icon('heroicon-o-truck')
            ->iconColor('warning')
            ->actions([
                Action::make('view')
                    ->label(__('logistics.notify.open', [], 'ar'))
                    ->url(DriverResource::getUrl('view', ['record' => $event->driver], panel: 'admin'))
                    ->markAsRead(),
            ])
            ->sendToDatabase($staff);
    }
}
