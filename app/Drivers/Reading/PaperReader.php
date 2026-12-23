<?php

namespace App\Drivers\Reading;

use App\Enums\DriverDocument;

/** Turns a photo of a paper into its fields (ADR 0010). */
interface PaperReader
{
    /** Set up. If not, the photo is kept and the driver types the rows. */
    public function isReady(): bool;

    /** @throws PaperNotRead */
    public function read(DriverDocument $paper, string $path, string $mimeType): PaperReading;
}
