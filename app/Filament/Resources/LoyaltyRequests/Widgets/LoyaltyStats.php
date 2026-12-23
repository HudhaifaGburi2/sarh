<?php

namespace App\Filament\Resources\LoyaltyRequests\Widgets;

use App\Enums\RewardStatus;
use App\Enums\ShipmentStatus;
use App\Filament\Resources\LoyaltyRewards\LoyaltyRewardResource;
use App\Models\LoyaltyEntry;
use App\Models\LoyaltyRequest;
use App\Models\Shipment;
use App\Support\Money;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Livewire\Attributes\On;

/** What the program costs: points still out, and the rewards handed over this year. */
class LoyaltyStats extends StatsOverviewWidget
{
    protected static bool $isDiscovered = false;

    protected ?string $pollingInterval = null;

    /** Counted again when a request was handled on the same page. */
    #[On('reward-settled')]
    public function countAgain(): void
    {
        $this->cachedStats = null;
    }

    protected function getStats(): array
    {
        $year = now(config('sarh.display_timezone'))->startOfYear()->utc();
        $count = fn (RewardStatus $status): int => LoyaltyRequest::query()->where('status', $status)->count();
        $given = LoyaltyRequest::query()->where('status', RewardStatus::Given)->where('given_at', '>=', $year);
        $cost = (string) ($given->sum('cost_usd') ?: '0');
        $trips = Shipment::query()->where('status', ShipmentStatus::Closed)->where('closed_at', '>=', $year)->count();
        $points = (int) LoyaltyEntry::query()->sum('points');

        return [
            Stat::make(__('loyalty.stats.waiting'), $waiting = $count(RewardStatus::Requested))
                ->description(__('loyalty.stats.waiting_text', ['count' => $count(RewardStatus::Approved)]))->color($waiting > 0 ? 'warning' : 'gray')->icon(Heroicon::OutlinedInboxArrowDown),
            Stat::make(__('loyalty.stats.owed'), number_format($points))->description(__('loyalty.stats.owed_text', ['value' => LoyaltyRewardResource::worth($points)]))->icon(Heroicon::OutlinedStar),
            Stat::make(__('loyalty.stats.cost'), Money::text($cost, 'USD'))->description(__('loyalty.stats.cost_text', ['count' => $given->count()]))->icon(Heroicon::OutlinedGift),
            Stat::make(__('loyalty.stats.per_trip'), $trips > 0 ? Money::text(bcdiv($cost, (string) $trips, 2), 'USD') : '—')
                ->description(__('loyalty.stats.per_trip_text', ['count' => $trips]))->icon(Heroicon::OutlinedTruck),
        ];
    }
}
