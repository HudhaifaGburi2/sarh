<?php

namespace App\Drivers;

use App\Enums\DriverStatus;
use App\Enums\NewsKind;
use App\Models\Driver;
use App\Models\Load;
use App\Notifications\DriverNews;
use Illuminate\Support\Carbon;

/** Tells a driver before the licence, the سنوية or the passport runs out: loads stop with it. */
final class RemindOfPapers
{
    /** Days before the end. Each is told once, also when the schedule missed a day. */
    private const BEFORE = [3, 14, 30];

    /** @return int how many papers are close to their end */
    public function __invoke(): int
    {
        $today = Carbon::parse(Load::today());
        $count = 0;

        Driver::query()->with(['user', 'vehicle'])->where('status', DriverStatus::Approved)->lazyById(200)->each(function (Driver $driver) use ($today, &$count): void {
            foreach (self::papers($driver) as $paper => $ends) {
                $left = $ends ? (int) $today->diffInDays($ends) : null;
                $step = $left === null || $left < 0 ? null : collect(self::BEFORE)->first(fn (int $days): bool => $left <= $days);

                if ($step !== null) {
                    DriverNews::tell($driver, NewsKind::PaperExpiring, '#file', fn (string $locale): array => [
                        'paper' => __("logistics.expiry.{$paper}", [], $locale),
                        'date' => $ends->locale($locale === 'ar' ? 'ar_IQ' : 'en')->translatedFormat('j F Y'),
                    ], "{$paper}:{$ends->toDateString()}:{$step}");
                    $count++;
                }
            }
        });

        return $count;
    }

    /** @return array<string, Carbon|null> */
    private static function papers(Driver $driver): array
    {
        return ['licence' => $driver->licence_expires_on, 'registration' => $driver->vehicle?->registration_expires_on, 'passport' => $driver->passport_expires_on];
    }
}
