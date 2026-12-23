<?php

namespace Tests\Support;

use App\PhoneLogin\OtpChannel;

/** Codes go into this array instead of a phone. */
final class ArrayOtpChannel implements OtpChannel
{
    /** @var list<string> */
    public static array $codes = [];

    public function name(): string
    {
        return 'array';
    }

    public function isReady(): bool
    {
        return true;
    }

    public function send(string $phoneE164, string $code, string $locale): void
    {
        self::$codes[] = $code;
    }
}
