<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\QuoteRequests\QuoteRequestResource;
use App\Models\QuoteRequest;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Collection;

/** Dashboard bar charts over the last 90 days of requests (spam left out). */
abstract class QuoteChart extends ChartWidget
{
    public const DAYS = 90;

    public const TOP = 8;

    protected ?string $maxHeight = '18rem';

    public static function canView(): bool
    {
        return QuoteRequestResource::canViewAny();
    }

    /** @return array<string, int> label => requests */
    abstract protected function counts(): array;

    protected function getType(): string
    {
        return 'bar';
    }

    /** @return Collection<int, QuoteRequest> */
    protected function recent(): Collection
    {
        return QuoteRequest::query()->genuine()->where('created_at', '>=', now()->subDays(self::DAYS))->with('product')->get();
    }

    protected function getData(): array
    {
        $counts = $this->counts();

        return [
            'datasets' => [['label' => __('quote.admin.widgets.requests'), 'data' => array_values($counts)]],
            'labels' => array_keys($counts),
        ];
    }

    protected function getOptions(): array
    {
        return [
            'indexAxis' => 'y',
            'plugins' => ['legend' => ['display' => false]],
            'scales' => ['x' => ['ticks' => ['precision' => 0]]],
        ];
    }
}
