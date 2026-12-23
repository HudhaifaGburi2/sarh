<?php

namespace App\PhoneLogin;

/** Carries a sign-in code to a phone. An SMS channel can be added beside WhatsApp later. */
interface OtpChannel
{
    public function name(): string;

    /** Whether it can send now; sign-in by phone is closed while it cannot. */
    public function isReady(): bool;

    /** @throws OtpNotSent */
    public function send(string $phoneE164, string $code, string $locale): void;
}
