<?php

namespace App\Drivers\Reading;

use BackedEnum;

/** Turns a photo of a paper into its fields (ADR 0010). */
interface PaperReader
{
    /** Set up. If not, the photo is kept and the driver types the rows. */
    public function isReady(): bool;

    /**
     * @param  BackedEnum  $paper  its value is the paper's name in reader/
     *
     * @throws PaperNotRead
     */
    public function read(BackedEnum $paper, string $path, string $mimeType): PaperReading;
}
