<?php

namespace App\Support;

use Propaganistas\LaravelPhone\PhoneNumber;
use Throwable;

/** Phone numbers stored in E.164 (+9647…) and shown as +964 7XX XXX XXXX. */
final class Phone
{
    public static function international(string $e164): string
    {
        try {
            return (new PhoneNumber($e164))->formatInternational();
        } catch (Throwable) {
            return $e164;
        }
    }
}
