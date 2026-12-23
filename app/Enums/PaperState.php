<?php

namespace App\Enums;

/** How a paper of a trip looks to the driver: what they have to do about it, if anything. */
enum PaperState: string
{
    /** Not for this trip, or not yet. */
    case None = 'none';
    /** Photograph it now: the trip waits for it. */
    case Wanted = 'wanted';
    /** We know it already; the photo would still help. */
    case Optional = 'optional';
    /** Being read. The driver does not wait for it. */
    case Reading = 'reading';
    /** The photo shows something else: take it again. */
    case Again = 'again';
    case Sent = 'sent';
    case Confirmed = 'confirmed';
}
