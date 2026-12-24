<?php

namespace App\Filament\Resources\LoyaltyRequests\Pages;

use App\Enums\RewardStatus;
use App\Filament\Resources\LoyaltyRequests\LoyaltyRequestResource;
use App\Filament\Resources\LoyaltyRequests\Widgets\LoyaltyStats;
use App\Loyalty\Program;
use App\Models\LoyaltyRequest;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListLoyaltyRequests extends ListRecords
{
    protected static string $resource = LoyaltyRequestResource::class;

    public function getSubheading(): ?string
    {
        return app(Program::class)->isOpen() ? null : __('loyalty.hints.closed');
    }

    protected function getHeaderWidgets(): array
    {
        return [LoyaltyStats::class];
    }

    /** @return array<string, Tab> */
    public function getTabs(): array
    {
        $tab = fn (string $name, RewardStatus ...$statuses): Tab => Tab::make(__("loyalty.tabs.{$name}"))
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereIn('status', $statuses))
            // A request that left the tab while its form was open is still found, to say what became of it.
            ->excludeQueryWhenResolvingRecord();
        $count = fn (RewardStatus $status): ?string => (string) (LoyaltyRequest::query()->where('status', $status)->count() ?: '') ?: null;

        return [
            'waiting' => $tab('waiting', RewardStatus::Requested)->badge(fn (): ?string => $count(RewardStatus::Requested))->badgeColor('warning'),
            'to_give' => $tab('to_give', RewardStatus::Approved)->badge(fn (): ?string => $count(RewardStatus::Approved)),
            'done' => $tab('done', RewardStatus::Given, RewardStatus::Refused, RewardStatus::Cancelled),
            'all' => Tab::make(__('loyalty.tabs.all')),
        ];
    }
}
