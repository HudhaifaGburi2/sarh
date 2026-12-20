<?php

namespace App\Filament\Widgets;

/** The most requested grades in the last 90 days. */
class QuotesByProductChart extends QuoteChart
{
    protected static ?int $sort = 4;

    public function getHeading(): string
    {
        return __('quote.admin.widgets.by_product');
    }

    protected function counts(): array
    {
        return $this->recent()
            ->countBy(fn ($quote): string => $quote->productName() ?: __('quote.admin.widgets.general'))
            ->sortDesc()->take(self::TOP)->all();
    }
}
