<?php

namespace App\WhatsApp;

use RuntimeException;
use Throwable;

/**
 * WhatsApp refused, or could not be reached. The message never holds a phone or what was said.
 * $retry: the same call may work in a moment. $isOurs: it works once a person has put our account right.
 */
final class GatewayError extends RuntimeException
{
    public function __construct(string $message, public readonly bool $retry = false, ?Throwable $previous = null, public readonly bool $isOurs = false)
    {
        parent::__construct($message, 0, $previous);
    }
}
