<?php

namespace App\Enums;

/** Of a WhatsApp message. Meta's reports can arrive out of order, so an outgoing one only moves forward. */
enum MessageStatus: string
{
    case Received = 'received';
    case Handled = 'handled';
    case Queued = 'queued';
    case Sending = 'sending';
    case Sent = 'sent';
    case Delivered = 'delivered';
    case Read = 'read';
    case Failed = 'failed';

    public function rank(): int
    {
        return match ($this) {
            self::Received, self::Queued => 0,
            self::Sending => 1,
            self::Sent => 2,
            // Meta can report a failure after "sent", never after "delivered".
            self::Failed => 3,
            self::Delivered => 4,
            self::Read, self::Handled => 5,
        };
    }
}
