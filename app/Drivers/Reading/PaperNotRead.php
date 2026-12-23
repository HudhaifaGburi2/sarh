<?php

namespace App\Drivers\Reading;

use RuntimeException;

/** The provider gave no usable answer. The message is a reason, never anything from the paper. */
class PaperNotRead extends RuntimeException
{
    public function __construct(string $reason, public readonly bool $retry = false)
    {
        parent::__construct($reason);
    }
}
