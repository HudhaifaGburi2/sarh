<?php

namespace App\PhoneLogin;

use App\Models\OtpChallenge;
use App\Models\User;
use App\Support\Phone;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Sign-in with a phone number and a six-digit code (ADR 0009), shared by the driver app's
 * API and the merchant account page. Staff accounts can never be opened this way: one
 * stolen SIM must not open the admin.
 */
final class PhoneLogin
{
    public function __construct(private readonly OtpChannel $channel) {}

    public function isOpen(): bool
    {
        return $this->channel->isReady();
    }

    /**
     * Sends a new code; earlier codes for the phone stop working.
     *
     * @return string the phone in E.164
     *
     * @throws ValidationException
     */
    public function request(string $phone, ?string $ip): string
    {
        $e164 = Phone::e164($phone) ?? self::fail('phone', 'phone');

        if (! $this->isOpen()) {
            self::fail('phone', 'closed');
        }

        $this->throttle($e164, $ip);

        $code = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);

        DB::transaction(function () use ($e164, $code, $ip): void {
            OtpChallenge::query()->where('phone_e164', $e164)->whereNull('consumed_at')->update(['consumed_at' => now()]);
            OtpChallenge::query()->create([
                'phone_e164' => $e164,
                'channel' => $this->channel->name(),
                'code_hash' => self::hash($e164, $code),
                'expires_at' => now()->addMinutes((int) config('sarh.phone_login.minutes')),
                'ip_hash' => $ip ? hash_hmac('sha256', $ip, (string) config('app.key')) : null,
            ]);
        }, attempts: 3); // new phones asking at the same moment can lock each other out: the database ends one, and it goes again

        try {
            $this->channel->send($e164, $code, app()->getLocale());
        } catch (OtpNotSent $e) {
            report($e);
            self::fail('phone', 'not_sent');
        }

        return $e164;
    }

    /**
     * Checks the code and signs the phone's owner in, creating the account the first time.
     *
     * @throws ValidationException
     */
    public function verify(string $phone, string $code): User
    {
        $e164 = Phone::e164($phone) ?? self::fail('phone', 'phone');

        // The attempt is counted and committed before anything is refused.
        $ok = DB::transaction(function () use ($e164, $code): bool {
            $challenge = OtpChallenge::query()->where('phone_e164', $e164)->latest('id')->lockForUpdate()->first();

            if (! $challenge || $challenge->consumed_at || $challenge->expires_at->isPast()
                || $challenge->attempts >= (int) config('sarh.phone_login.attempts')) {
                return false;
            }

            $matches = hash_equals($challenge->code_hash, self::hash($e164, $code));
            $challenge->update(['attempts' => $challenge->attempts + 1, 'consumed_at' => $matches ? now() : null]);

            return $matches;
        });

        if (! $ok) {
            self::fail('code', 'code');
        }

        $user = PhoneAccount::open($e164) ?? self::fail('code', 'not_allowed');
        $user->forceFill(['last_login_at' => now(), 'locale' => app()->getLocale()])->save();

        Auth::guard('web')->login($user, remember: true);

        if (request()->hasSession()) {
            request()->session()->regenerate();
        }

        return $user;
    }

    /** Once a month a new code, however often the app or the account is opened in between. */
    public static function isOver(User $user): bool
    {
        return (bool) $user->last_login_at?->lt(now()->subDays((int) config('sarh.phone_login.days')));
    }

    public static function signOut(): void
    {
        Auth::guard('web')->logout();

        if (request()->hasSession()) {
            request()->session()->invalidate();
            request()->session()->regenerateToken();
        }
    }

    private function throttle(string $e164, ?string $ip): void
    {
        $limits = [
            ['otp:wait:'.$e164, 1, 60],
            ['otp:phone:'.$e164, (int) config('sarh.phone_login.per_hour_phone'), 3600],
            ['otp:ip:'.sha1((string) $ip), (int) config('sarh.phone_login.per_hour_ip'), 3600],
            ['otp:total', (int) config('sarh.phone_login.per_hour_total'), 3600],
        ];

        foreach ($limits as [$key, $max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                self::fail('phone', 'too_many', ['seconds' => RateLimiter::availableIn($key)]);
            }
        }

        foreach ($limits as [$key, , $decay]) {
            RateLimiter::hit($key, $decay);
        }
    }

    private static function hash(string $e164, string $code): string
    {
        return hash_hmac('sha256', "otp:{$e164}:{$code}", (string) config('app.key'));
    }

    /** @param array<string, mixed> $replace */
    private static function fail(string $field, string $reason, array $replace = []): never
    {
        throw ValidationException::withMessages([$field => __("account.errors.{$reason}", $replace)]);
    }
}
