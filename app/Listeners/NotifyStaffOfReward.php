<?php

namespace App\Listeners;

use App\Events\RewardChosen;
use App\Filament\Resources\LoyaltyRequests\LoyaltyRequestResource;
use App\Filament\Support\StaffTray;
use App\Loyalty\Points;
use Illuminate\Contracts\Queue\ShouldQueue;

/** A driver chose a reward: the office answers. */
class NotifyStaffOfReward implements ShouldQueue
{
    public function handle(RewardChosen $event): void
    {
        $request = $event->request;

        StaffTray::send(
            __('loyalty.notify.title', ['name' => $request->driver->full_name], 'ar'),
            __('loyalty.notify.text', ['reward' => $request->reward->name('ar'), 'points' => Points::text($request->points, 'ar')], 'ar'),
            'heroicon-o-gift', 'info', __('loyalty.notify.open', [], 'ar'), LoyaltyRequestResource::getUrl(panel: 'admin'),
        );
    }
}
