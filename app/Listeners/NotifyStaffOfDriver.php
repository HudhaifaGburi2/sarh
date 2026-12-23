<?php

namespace App\Listeners;

use App\Events\DriverPaperRenewed;
use App\Events\DriverSubmitted;
use App\Filament\Resources\Drivers\DriverResource;
use App\Filament\Support\StaffTray;
use Illuminate\Contracts\Queue\ShouldQueue;

/** Puts a driver waiting for approval, or for a new date, in the notification tray of everyone who can help. */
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

    public function handlePaperRenewed(DriverPaperRenewed $event): void
    {
        StaffTray::send(
            __('logistics.notify.renewed', ['name' => $event->driver->full_name, 'paper' => __("logistics.documents.{$event->document->value}", [], 'ar')], 'ar'),
            __('logistics.notify.renewed_hint', [], 'ar'),
            'heroicon-o-identification', 'warning',
            __('logistics.notify.open', [], 'ar'),
            DriverResource::getUrl('view', ['record' => $event->driver], panel: 'admin'),
        );
    }
}
