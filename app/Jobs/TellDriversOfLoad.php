<?php

namespace App\Jobs;

use App\Enums\NewsKind;
use App\Listeners\TellDriverInApp;
use App\Loads\LoadDrivers;
use App\Models\Driver;
use App\Models\Load;
use App\Notifications\DriverNews;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * A new load goes to the app of every driver who may take it now. With early access it runs
 * again each time it opens for another level (ADR 0017), and nobody hears of it twice.
 */
final class TellDriversOfLoad implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly int $loadId) {}

    public function handle(): void
    {
        $load = Load::query()->with(['product', 'loadingSite', 'destination'])->find($this->loadId);

        if ($load && $load->status->isRunning() && ! $load->isOver()) {
            LoadDrivers::of($load)->each(fn (Driver $driver) => DriverNews::tell($driver, NewsKind::NewLoad, "#load-{$load->id}", TellDriverInApp::road($load), "load:{$load->id}", $load->id));
        }
    }
}
