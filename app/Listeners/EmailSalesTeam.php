<?php

namespace App\Listeners;

use App\Events\QuoteRequested;
use App\Mail\QuoteReceived;
use App\Settings\SalesSettings;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Mail;

/** Emails each new quotation request to the sales address in Settings › Sales, in Arabic. */
class EmailSalesTeam implements ShouldQueue
{
    public function __construct(private readonly SalesSettings $settings) {}

    public function handle(QuoteRequested $event): void
    {
        if (blank($this->settings->sales_email)) {
            return;
        }

        Mail::to($this->settings->sales_email)->locale('ar')->send(new QuoteReceived($event->quote));
    }
}
