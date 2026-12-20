<?php

namespace App\Filament\Widgets;

use App\Enums\QuoteStatus;
use App\Filament\Resources\QuoteRequests\QuoteRequestResource;
use App\Models\QuoteRequest;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Dashboard: requests today and this week, the open pipeline and the 90-day conversion. */
class QuoteStats extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected ?string $pollingInterval = '60s';

    public static function canView(): bool
    {
        return QuoteRequestResource::canViewAny();
    }

    protected function getStats(): array
    {
        $today = now(config('sarh.display_timezone'))->startOfDay();
        $count = fn ($from, $until = null): int => QuoteRequest::query()->genuine()
            ->where('created_at', '>=', $from->copy()->utc())
            ->when($until, fn ($query) => $query->where('created_at', '<', $until->copy()->utc()))
            ->count();

        $daily = collect(range(6, 0))->map(fn (int $days): int => $count($today->copy()->subDays($days), $today->copy()->subDays($days - 1)))->all();
        $received90 = $count(now()->subDays(90));
        $won90 = QuoteRequest::query()->where('status', QuoteStatus::Won)->where('created_at', '>=', now()->subDays(90))->count();
        $waiting = QuoteRequest::query()->where('status', QuoteStatus::New)->count();

        return [
            Stat::make(__('quote.admin.widgets.today'), $count($today))
                ->description(__('quote.admin.widgets.yesterday', ['count' => $count($today->copy()->subDay(), $today)]))
                ->icon(Heroicon::OutlinedInboxArrowDown),
            Stat::make(__('quote.admin.widgets.week'), $count($today->copy()->subDays(6)))
                ->description(__('quote.admin.widgets.previous_week', ['count' => $count($today->copy()->subDays(13), $today->copy()->subDays(6))]))
                ->chart($daily)
                ->color('info'),
            Stat::make(__('quote.admin.widgets.open'), QuoteRequest::query()->open()->count())
                ->description(__('quote.admin.widgets.new_waiting', ['count' => $waiting]))
                ->color($waiting > 0 ? 'warning' : 'gray')
                ->url(QuoteRequestResource::getUrl('board')),
            Stat::make(__('quote.admin.widgets.won'), $won90)
                ->description(__('quote.admin.widgets.conversion', ['percent' => $received90 > 0 ? (int) round(100 * $won90 / $received90) : 0]))
                ->color('success'),
        ];
    }
}
