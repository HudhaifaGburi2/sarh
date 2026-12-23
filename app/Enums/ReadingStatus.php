<?php

namespace App\Enums;

/** A paper's way from the photo to the driver's or the trip's file. */
enum ReadingStatus: string
{
    case Queued = 'queued';
    /** Read: the driver looks at it, or is asked about a doubtful row. */
    case Check = 'check';
    case Confirmed = 'confirmed';
    case Failed = 'failed';
    /** Kept as a photo only: this kind of paper is not read. */
    case Kept = 'kept';
}
