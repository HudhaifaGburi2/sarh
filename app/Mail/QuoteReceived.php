<?php

namespace App\Mail;

use App\Filament\Resources\QuoteRequests\QuoteRequestResource;
use App\Models\QuoteRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** New quotation request, for the sales team. */
class QuoteReceived extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly QuoteRequest $quote) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('quote.mail.subject', ['reference' => $this->quote->reference, 'company' => $this->quote->company]),
            replyTo: array_filter([$this->quote->email]),
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.quote-received', with: [
            'quote' => $this->quote,
            'adminUrl' => QuoteRequestResource::getUrl('view', ['record' => $this->quote], panel: 'admin'),
        ]);
    }
}
