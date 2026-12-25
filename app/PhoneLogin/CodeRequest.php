<?php

namespace App\PhoneLogin;

/** What became of asking for a code on a page. */
final readonly class CodeRequest
{
    /** @param bool $sent false: the person takes the code from the chat (PhoneLogin::chatLink) */
    public function __construct(public string $phone, public bool $sent) {}
}
