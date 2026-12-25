<?php

namespace App\PhoneLogin;

/**
 * No code leaves by itself: the person asks our WhatsApp bot for it (PhoneLogin::codeInChat). It works
 * before Meta has approved the template of the code, and nobody can make us send codes to others.
 */
final class ChatOtpChannel implements OtpChannel
{
    public function name(): string
    {
        return 'chat';
    }

    public function isReady(): bool
    {
        return false;
    }

    public function send(string $phoneE164, string $code, string $locale): void
    {
        throw new OtpNotSent('Codes are given only in the chat.');
    }
}
