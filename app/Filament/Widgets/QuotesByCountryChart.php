<?php

namespace App\Filament\Widgets;

/** Where the last 90 days of requests came from. */
class QuotesByCountryChart extends QuoteChart
{
    protected static ?int $sort = 5;

    public function getHeading(): string
    {
        return __('quote.admin.widgets.by_country');
    }

    protected function counts(): array
    {
        return $this->recent()
            ->countBy(fn ($quote): string => $quote->countryName())
            ->sortDesc()->take(self::TOP)->all();
    }
}
