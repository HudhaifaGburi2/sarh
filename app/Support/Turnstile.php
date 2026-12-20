<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;
use Throwable;

/** Cloudflare Turnstile, the quote form's bot check. Off until both keys are set. */
final class Turnstile
{
    public const VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    public static function enabled(): bool
    {
        return filled(config('sarh.turnstile.site_key')) && filled(config('sarh.turnstile.secret'));
    }

    public static function siteKey(): ?string
    {
        return config('sarh.turnstile.site_key');
    }

    public static function verify(?string $token, ?string $ip = null): bool
    {
        if (! self::enabled()) {
            return true;
        }

        if (blank($token)) {
            return false;
        }

        try {
            return (bool) Http::asForm()->timeout(5)->post(self::VERIFY_URL, array_filter([
                'secret' => config('sarh.turnstile.secret'),
                'response' => $token,
                'remoteip' => $ip,
            ]))->json('success', false);
        } catch (Throwable) {
            // Cloudflare unreachable: refuse rather than let bots through.
            return false;
        }
    }
}
