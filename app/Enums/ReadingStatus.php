<?php

namespace App\Enums;

/** A paper's way from the photo to the driver's file. */
enum ReadingStatus: string
{
    case Queued = 'queued';
    /** Read: the driver looks at it, or is asked about a doubtful row. */
    case Check = 'check';
    case Confirmed = 'confirmed';
    case Failed = 'failed';
}
