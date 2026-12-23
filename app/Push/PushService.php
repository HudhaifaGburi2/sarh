<?php

namespace App\Push;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * The address a browser gives us for its notifications. Our server will write to it, so only
 * the browsers' own services are allowed: never an address inside our network.
 */
final class PushService implements ValidationRule
{
    private const HOSTS = ['fcm.googleapis.com'];

    private const ENDINGS = ['.push.services.mozilla.com', '.push.apple.com', '.notify.windows.com'];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! self::allows($value)) {
            $fail(__('driver.errors.check'));
        }
    }

    public static function allows(string $address): bool
    {
        $url = parse_url($address);
        $host = strtolower($url['host'] ?? '');

        return ($url['scheme'] ?? '') === 'https' && ! isset($url['port']) && ! isset($url['user'])
            && (in_array($host, self::HOSTS, true) || collect(self::ENDINGS)->contains(fn (string $ending): bool => str_ends_with($host, $ending)));
    }
}
