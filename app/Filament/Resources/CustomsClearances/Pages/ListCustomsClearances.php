<?php

namespace App\Filament\Resources\CustomsClearances\Pages;

use App\Enums\ClearanceStatus;
use App\Filament\Resources\CustomsClearances\CustomsClearanceResource;
use App\Filament\Resources\CustomsClearances\Widgets\CustomsStats;
use App\Models\CustomsClearance;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListCustomsClearances extends ListRecords
{
    protected static string $resource = CustomsClearanceResource::class;

    public function getSubheading(): string
    {
        return __('customs.hints.list');
    }

    protected function getHeaderWidgets(): array
    {
        return [CustomsStats::class];
    }

    /** @return array<string, Tab> */
    public function getTabs(): array
    {
        $count = fn (ClearanceStatus ...$statuses): ?string => (string) (CustomsClearance::query()->whereIn('status', $statuses)->count() ?: '') ?: null;
        $tab = fn (string $name, ClearanceStatus ...$statuses): Tab => Tab::make(__("customs.tabs.{$name}"))->modifyQueryUsing(fn (Builder $query): Builder => $query->whereIn('status', $statuses));

        return [
            'collecting' => $tab('collecting', ClearanceStatus::Collecting)->badge(fn (): ?string => $count(ClearanceStatus::Collecting)),
            'submitted' => $tab('submitted', ClearanceStatus::Submitted)->badge(fn (): ?string => $count(ClearanceStatus::Submitted)),
            'answer' => $tab('answer', ClearanceStatus::Query, ClearanceStatus::Rejected)->badge(fn (): ?string => $count(ClearanceStatus::Query, ClearanceStatus::Rejected))->badgeColor('warning'),
            'cleared' => $tab('cleared', ClearanceStatus::Cleared),
            'all' => Tab::make(__('customs.tabs.all')),
        ];
    }
}
