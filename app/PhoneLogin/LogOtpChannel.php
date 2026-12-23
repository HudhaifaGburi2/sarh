<?php

namespace App\PhoneLogin;

use Illuminate\Support\Facades\Log;

/** Development only: the code is written to the log. Closed in production. */
final class LogOtpChannel implements OtpChannel
{
    public function name(): string
    {
        return 'log';
    }

    public function isReady(): bool
    {
        return ! app()->isProduction();
    }

    public function send(string $phoneE164, string $code, string $locale): void
    {
        if (! $this->isReady()) {
            throw new OtpNotSent('Sign-in codes are never logged in production.');
        }

        Log::info("Sign-in code for {$phoneE164}: {$code}");
    }
}
