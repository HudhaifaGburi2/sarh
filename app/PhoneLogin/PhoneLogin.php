<?php

namespace App\PhoneLogin;

use App\Models\OtpChallenge;
use App\Models\User;
use App\Settings\BotSettings;
use App\Support\Phone;
use App\Support\WhatsApp;
use App\WhatsApp\Gateway;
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
    public function __construct(private readonly OtpChannel $channel, private readonly Gateway $gateway, private readonly BotSettings $bot) {}

    public function isOpen(): bool
    {
        return $this->channel->isReady() || $this->chatLink() !== null;
    }

    /** Our bot's chat with "sign-in code" written: the person sends it, and the bot answers with the code. */
    public function chatLink(): ?string
    {
        return config('sarh.features.whatsapp_bot') && $this->gateway->isReady() && filled($this->bot->bot_phone_e164)
            ? WhatsApp::to((string) $this->bot->bot_phone_e164, (string) (__('bot.words.code')[0] ?? '')) : null;
    }

    /**
     * A code for someone who writes to our bot from this phone, which proves that it is theirs. The
     * limits are its own: whoever types the phone on a page cannot use them up.
     *
     * @return string|null null when they asked too often
     */
    public function codeInChat(string $e164): ?string
    {
        $limits = [
            ['otp:chat:wait:'.$e164, 1, 60],
            ['otp:chat:phone:'.$e164, (int) config('sarh.phone_login.per_hour_phone'), 3600],
            ['otp:total', (int) config('sarh.phone_login.per_hour_total'), 3600],
        ];

        return self::waitFor($limits) === 0 ? $this->newCode($e164, 'chat', (int) config('sarh.phone_login.chat_minutes')) : null;
    }

    /**
     * Sends a new code; earlier codes for the phone stop working.
     *
     * @throws ValidationException
     */
    public function request(string $phone, ?string $ip): CodeRequest
    {
        $e164 = Phone::e164($phone) ?? self::fail('phone', 'phone');

        if (! $this->isOpen()) {
            self::fail('phone', 'closed');
        }

        // Only the chat gives codes now: nothing is sent, and a code they already have there keeps working.
        if (! $this->channel->isReady()) {
            return new CodeRequest($e164, sent: false);
        }

        $this->throttle($e164, $ip);
        $code = $this->newCode($e164, $this->channel->name(), (int) config('sarh.phone_login.minutes'), $ip);

        try {
            $this->channel->send($e164, $code, app()->getLocale());
        } catch (OtpNotSent $e) {
            report($e);

            // Meta refuses the template until the company is verified; the chat still works.
            return $this->chatLink() !== null ? new CodeRequest($e164, sent: false) : self::fail('phone', 'not_sent');
        }

        return new CodeRequest($e164, sent: true);
    }

    /** Earlier codes for the phone stop working. */
    private function newCode(string $e164, string $channel, int $minutes, ?string $ip = null): string
    {
        $code = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);

        DB::transaction(function () use ($e164, $code, $channel, $minutes, $ip): void {
            OtpChallenge::query()->where('phone_e164', $e164)->whereNull('consumed_at')->update(['consumed_at' => now()]);
            OtpChallenge::query()->create([
                'phone_e164' => $e164,
                'channel' => $channel,
                'code_hash' => self::hash($e164, $code),
                'expires_at' => now()->addMinutes($minutes),
                'ip_hash' => $ip ? hash_hmac('sha256', $ip, (string) config('app.key')) : null,
            ]);
        }, attempts: 3); // new phones asking at the same moment can lock each other out: the database ends one, and it goes again

        return $code;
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

        if ($seconds = self::waitFor($limits)) {
            self::fail('phone', 'too_many', ['seconds' => $seconds]);
        }
    }

    /**
     * @param  list<array{0: string, 1: int, 2: int}>  $limits  key, how many, in how many seconds
     * @return int seconds to wait; 0 when it is allowed, and counted
     */
    private static function waitFor(array $limits): int
    {
        foreach ($limits as [$key, $max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                return max(1, RateLimiter::availableIn($key));
            }
        }

        foreach ($limits as [$key, , $decay]) {
            RateLimiter::hit($key, $decay);
        }

        return 0;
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
