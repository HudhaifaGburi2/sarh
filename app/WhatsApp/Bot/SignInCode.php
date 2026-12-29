<?php

namespace App\WhatsApp\Bot;

use App\Http\Controllers\AccountController;
use App\PhoneLogin\PhoneLogin;
use App\WhatsApp\Incoming;
use App\WhatsApp\Reply;

/**
 * The code that opens the website and the driver app with the number of this chat (ADR 0021). WhatsApp has
 * proved the number. Until they have signed in once it comes by itself, with the message that ends a
 * registration or a request. After that they ask for it.
 */
final class SignInCode implements Flow
{
    public function __construct(private readonly PhoneLogin $login) {}

    public function prefix(): string
    {
        return 'code';
    }

    public function current(Chat $chat): ?Reply
    {
        return null;
    }

    public function input(Chat $chat, Incoming $incoming): Reply|false
    {
        return $incoming->type === 'text' && self::isOpen() && in_array($incoming->plain(), (array) __('bot.words.code'), true) ? $this->give($chat) : false;
    }

    public function button(Chat $chat, string $action, string $value): Reply|false
    {
        return self::isOpen() ? $this->give($chat) : false;
    }

    /** The same message with the new account and a code, for someone who has not signed in yet. */
    public function with(Chat $chat, Reply $reply, bool $asDriver): Reply
    {
        $user = $chat->user();
        $page = $this->page($asDriver);

        if (! $user || $user->last_login_at || ! $page || ! $code = $this->login->codeInChat((string) $user->phone_e164)) {
            return $reply;
        }

        $reply = $reply->then(__('bot.code.ready', ['phone' => "\u{2066}{$user->phone_e164}\u{2069}", ...self::values($code)]))->branded()->asPrivate();

        // WhatsApp puts no button beside a link button, and a client keeps the way to sales: their link stands in the text.
        return $asDriver ? $reply->link(__('bot.buttons.account'), $page) : $reply->then(__('bot.buttons.account').":\n".$page);
    }

    /** @return array<string, string> the button that gives a driver a code, while the app is open */
    public static function forDriver(): array
    {
        return config('sarh.features.driver_app') ? ['code.new' => __('bot.buttons.code')] : [];
    }

    private static function isOpen(): bool
    {
        return config('sarh.features.driver_app') || config('sarh.features.client_portal');
    }

    private function page(bool $asDriver): ?string
    {
        $locale = $asDriver ? Language::ofDrivers() : app()->getLocale();

        return match (true) {
            $asDriver => config('sarh.features.driver_app') ? url($locale === 'ar' ? '/driver' : "/driver/{$locale}") : null,
            default => AccountController::isOpen() ? url("/{$locale}/account") : null,
        };
    }

    /** @return array{code: string, minutes: int} */
    private static function values(string $code): array
    {
        return ['code' => $code, 'minutes' => (int) config('sarh.phone_login.chat_minutes')];
    }

    private function give(Chat $chat): Reply
    {
        $code = $this->login->codeInChat((string) $chat->conversation->phone_e164);

        if ($code === null) {
            return Reply::text(__('bot.code.wait'))->buttons(['human' => __('bot.buttons.human')]);
        }

        $reply = Reply::text(__('bot.code.text', self::values($code)))->asPrivate();
        $isCompany = $chat->companies()->isNotEmpty();
        // Someone new came from one of the two pages, and only they know which.
        $page = $isCompany || $chat->driver() ? $this->page(! $isCompany) : null;

        return $page ? $reply->link(__('bot.buttons.account'), $page) : $reply;
    }
}
