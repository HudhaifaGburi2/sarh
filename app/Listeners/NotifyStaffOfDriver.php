<?php

namespace App\Listeners;

use App\Events\DriverSubmitted;
use App\Filament\Resources\Drivers\DriverResource;
use App\Filament\Support\StaffTray;
use Illuminate\Contracts\Queue\ShouldQueue;

/** Puts a driver waiting for approval in the notification tray of everyone who can approve. */
class NotifyStaffOfDriver implements ShouldQueue
{
    public function handle(DriverSubmitted $event): void
    {
        StaffTray::send(
            __('logistics.notify.title', ['name' => $event->driver->full_name], 'ar'),
            (string) $event->driver->vehicle?->plate(),
            'heroicon-o-truck', 'warning',
            __('logistics.notify.open', [], 'ar'),
            DriverResource::getUrl('view', ['record' => $event->driver], panel: 'admin'),
        );
    }
}
