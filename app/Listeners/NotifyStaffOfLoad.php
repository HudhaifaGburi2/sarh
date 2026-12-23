<?php

namespace App\Listeners;

use App\Events\LoadFilled;
use App\Events\PlaceLeft;
use App\Filament\Resources\Loads\LoadResource;
use App\Filament\Support\StaffTray;
use App\Models\Load;
use Illuminate\Contracts\Queue\ShouldQueue;

/** Tells the office when a load is full, and when a driver gives up a place they had taken. */
class NotifyStaffOfLoad implements ShouldQueue
{
    public function handleLoadFilled(LoadFilled $event): void
    {
        $this->send($event->load, __('loads.notify.filled', ['number' => $event->load->id], 'ar'), null, 'success');
    }

    public function handlePlaceLeft(PlaceLeft $event): void
    {
        if (! $event->hadTrip || $event->byStaff) {
            return;
        }

        $load = $event->place->announcement;
        $this->send(
            $load,
            __('loads.notify.left', ['name' => $event->place->driver->full_name, 'number' => $load->id], 'ar'),
            __('loads.notify.left_body', ['free' => $load->trucks_needed - $load->trucks_taken, 'needed' => $load->trucks_needed], 'ar'),
            'warning',
        );
    }

    private function send(Load $load, string $title, ?string $body, string $color): void
    {
        StaffTray::send($title, $body, 'heroicon-o-megaphone', $color, __('loads.notify.open', [], 'ar'), LoadResource::getUrl('view', ['record' => $load], panel: 'admin'));
    }
}
