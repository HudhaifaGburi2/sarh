<?php

namespace App\Support\Images;

/** Names and sizes of the image renditions (see HasResponsiveImages). */
final class ImageRenditions
{
    /** Media collections that hold photos. */
    public const COLLECTIONS = ['gallery', 'hero'];

    /** @var array<string, int> size name => width in pixels */
    public const WIDTHS = ['thumb' => 400, 'card' => 800, 'large' => 1600, 'xl' => 2400];

    /** @var array<string, int> format => quality, best format first */
    public const FORMATS = ['avif' => 52, 'webp' => 76, 'jpg' => 80];

    /** Photos narrower than this get a warning in the admin. */
    public const RECOMMENDED_WIDTH = 2000;

    /** Originals are scaled down to this long edge on upload. */
    public const MAX_EDGE = 4096;

    /** @var list<string> */
    public const ACCEPTED_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/heic', 'image/heif'];

    /** Upload limit in kilobytes (25 MB). */
    public const MAX_UPLOAD_KB = 25 * 1024;

    public static function name(string $size, string $format): string
    {
        return "{$size}-{$format}";
    }
}
