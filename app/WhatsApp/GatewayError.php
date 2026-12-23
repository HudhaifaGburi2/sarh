<?php

namespace App\WhatsApp;

use RuntimeException;
use Throwable;

/** WhatsApp refused, or could not be reached. The message never holds a phone or what was said. */
final class GatewayError extends RuntimeException
{
    public function __construct(string $message, public readonly bool $retry = false, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
