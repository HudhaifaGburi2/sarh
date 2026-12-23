<?php

namespace App\Customs;

use App\Enums\ClearanceStatus;
use App\Models\CustomsClearance;

/** Trucks cleared in a year: how fast, what they cost, and what that saved against the price before. */
final readonly class Report
{
    /**
     * @param  int  $billed  cleared trucks whose fee we know
     * @param  numeric-string  $fees
     * @param  int  $compared  those of them for which we know the price before too
     * @param  numeric-string  $saving
     * @param  float|null  $hours  from the declaration to "cleared", in the middle
     */
    private function __construct(public int $open, public int $cleared, public int $billed, public string $fees, public int $compared, public string $saving, public ?float $hours) {}

    public static function thisYear(): self
    {
        $cleared = CustomsClearance::query()->where('status', ClearanceStatus::Cleared)
            ->where('cleared_at', '>=', now((string) config('sarh.display_timezone'))->startOfYear()->utc())
            ->get(['id', 'status', 'usual_usd', 'fee_usd', 'submitted_at', 'cleared_at']);
        $sum = fn (iterable $amounts): string => collect($amounts)->reduce(fn (string $sum, string $amount): string => bcadd($sum, $amount, 2), '0.00');
        $billed = $cleared->pluck('fee_usd')->filter(fn (?string $fee): bool => $fee !== null);
        $savings = $cleared->map(fn (CustomsClearance $clearance): ?string => $clearance->savedUsd())->filter(fn (?string $saving): bool => $saving !== null);
        $hours = $cleared->map(fn (CustomsClearance $clearance): ?float => $clearance->submitted_at && $clearance->cleared_at ? max(0, $clearance->submitted_at->diffInMinutes($clearance->cleared_at)) / 60 : null)
            ->filter(fn (?float $hours): bool => $hours !== null)->median();

        return new self(CustomsClearance::query()->open()->count(), $cleared->count(), $billed->count(), $sum($billed), $savings->count(), $sum($savings), $hours === null ? null : round($hours, 1));
    }
}
