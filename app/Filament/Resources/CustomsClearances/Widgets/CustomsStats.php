<?php

namespace App\Filament\Resources\CustomsClearances\Widgets;

use App\Customs\Report;
use App\Filament\Resources\CustomsClearances\CustomsClearanceResource;
use App\Settings\CustomsSettings;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** What clearing trucks ourselves brought this year. */
class CustomsStats extends StatsOverviewWidget
{
    protected static bool $isDiscovered = false;

    protected ?string $pollingInterval = null;

    protected function getStats(): array
    {
        $year = Report::thisYear();

        return [
            Stat::make(__('customs.stats.cleared'), number_format($year->cleared))->description(trans_choice('customs.stats.cleared_text', $year->open))->icon(Heroicon::OutlinedCheckBadge),
            Stat::make(__('customs.stats.time'), $year->hours === null ? '—' : __('customs.stats.hours', ['hours' => $year->hours]))->description(__('customs.stats.time_text'))->icon(Heroicon::OutlinedClock),
            Stat::make(__('customs.stats.fees'), CustomsClearanceResource::usd($year->fees))->description(trans_choice('customs.stats.fees_text', $year->billed))->icon(Heroicon::OutlinedBanknotes),
            Stat::make(__('customs.stats.saving'), $year->compared > 0 ? CustomsClearanceResource::usd($year->saving) : '—')->icon(Heroicon::OutlinedArrowTrendingUp)
                ->description($year->compared > 0 ? trans_choice('customs.stats.saving_text', $year->compared, ['each' => CustomsClearanceResource::usd(bcdiv($year->saving, (string) $year->compared, 2))]) : __('customs.stats.'.(app(CustomsSettings::class)->usual_usd === null ? 'no_saving' : 'saving_later'))),
        ];
    }
}
