<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;

/**
 * The code by which something of a client's stands in an address (ADR 0032), as /account/k7m4q9tzw2c/orders: ten random signs that
 * cannot be counted through and say nothing. It is no key: who may open the page is asked every time.
 */
final class PublicId
{
    /** No signs that look alike, and a letter first, so that a code is never taken for a number. */
    private const LETTERS = 'abcdefghjkmnpqrstuvwxyz';

    private const SIGNS = self::LETTERS.'23456789';

    public const PATTERN = '[a-z][a-z0-9]{9}';

    public static function make(): string
    {
        $code = self::LETTERS[random_int(0, strlen(self::LETTERS) - 1)];
        while (strlen($code) < 10) {
            $code .= self::SIGNS[random_int(0, strlen(self::SIGNS) - 1)];
        }

        return $code;
    }

    /** Gives a new record its code. Called in booted(). */
    public static function give(Model $record): void
    {
        $record->getAttribute('public_id') ?? $record->setAttribute('public_id', self::make());
    }
}
