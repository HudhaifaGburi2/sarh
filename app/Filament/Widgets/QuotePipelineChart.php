<?php

namespace App\Filament\Widgets;

use App\Enums\QuoteStatus;

/** Where the last 90 days of requests stand now: new through won and lost. */
class QuotePipelineChart extends QuoteChart
{
    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = 'full';

    public function getHeading(): string
    {
        return __('quote.admin.widgets.pipeline');
    }

    protected function counts(): array
    {
        $byStatus = $this->recent()->countBy(fn ($quote): string => $quote->status->value);

        return collect(QuoteStatus::pipeline())
            ->mapWithKeys(fn (QuoteStatus $status): array => [$status->getLabel() => (int) ($byStatus[$status->value] ?? 0)])
            ->all();
    }
}
