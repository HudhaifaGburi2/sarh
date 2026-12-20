<?php

namespace App\Support\Images;

/** Result of ImageSanitizer::sanitize(). */
final readonly class SanitizedImage
{
    public function __construct(
        public string $path,
        public string $mime,
        public int $width,
        public int $height,
        public string $placeholder,
    ) {}
}
