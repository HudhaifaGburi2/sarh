<?php

namespace App\WhatsApp\Bot;

use App\Drivers\DriverLocked;
use App\Models\WhatsAppConversation;
use App\Models\WhatsAppMessage;
use App\Support\Digits;
use App\WhatsApp\Incoming;
use App\WhatsApp\Messenger;
use App\WhatsApp\Reply;
use Closure;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * The drivers' WhatsApp bot (ADR 0011): fixed steps with buttons, no free chat. It decides
 * which flow a message belongs to; the flows do the rest.
 */
final class Bot
{
    /** After this long without a message, the phone may belong to someone else. */
    private const QUIET_MONTHS = 6;

    /** After this long, a text that is not understood is a greeting again, not the next mistake. */
    private const FORGIVE_HOURS = 6;

    /** @param list<Flow> $flows in the order they are asked; the last one always has something to say */
    public function __construct(private readonly Messenger $messenger, private readonly array $flows) {}

    public function answer(WhatsAppConversation $conversation, Incoming $incoming, WhatsAppMessage $message): void
    {
        $quietSince = $conversation->last_inbound_at;
        // Whoever asked for a person still waits for one: staff say when it is done.
        $conversation->update([
            'last_inbound_at' => $message->sent_at,
            ...$quietSince?->lt(now()->subHours(self::FORGIVE_HOURS)) ? ['misses' => 0] : [],
        ]);

        // The answer to one of these questions is a personal value: the log does not keep it.
        if (array_intersect_key($conversation->state ?? [], ['fix' => true, 'owner' => true]) !== [] || in_array($conversation->state['quote']['step'] ?? null, ['company', 'name'], true) || Factory::asksName($conversation)) {
            $message->update(['body' => null]);
        }

        // Also from someone we cannot answer now: too many messages, or a hidden number.
        if ($incoming->button === 'human') {
            $conversation->update(['needs_person_at' => now()]);
        }

        $key = 'whatsapp-answers:'.$conversation->id;
        $limit = (int) config('sarh.whatsapp.per_chat_10_minutes');

        if (RateLimiter::attempts($key) >= $limit) {
            return;
        }

        // Many phones at once: the same ceiling for all, so an attack has a price we know.
        if (RateLimiter::tooManyAttempts('whatsapp-answers', (int) config('sarh.whatsapp.per_hour_total'))) {
            if (RateLimiter::attempt('whatsapp-answers-told', 1, fn () => true, 3600)) {
                report(new RuntimeException('The WhatsApp bot stopped answering: too many messages in one hour (SARH_WHATSAPP_PER_HOUR).'));
            }

            return;
        }

        RateLimiter::hit($key, 600);
        RateLimiter::hit('whatsapp-answers', 3600);

        Language::notice($conversation, $incoming);

        // Someone we know only from their quotation request gets their account, and its language, now.
        (new Chat($conversation))->merchants();

        $this->inItsLanguage($conversation, function () use ($conversation, $incoming, $message, $quietSince): void {
            $chat = new Chat($conversation, $incoming, $message->sent_at);

            try {
                $reply = $this->reply($chat, $incoming, $quietSince !== null && $quietSince->lt(now()->subMonths(self::QUIET_MONTHS)));
            } catch (DriverLocked) {
                // An old button, or staff changed the file meanwhile: show where the driver is.
                $reply = $this->current($chat->refresh());
            }

            if ($reply) {
                $this->messenger->reply($conversation, $reply);
            }
        });
    }

    /** Something broke while answering. */
    public function sorry(WhatsAppConversation $conversation): void
    {
        $this->inItsLanguage($conversation, fn () => $this->messenger->reply($conversation, Reply::text(__('bot.sorry'))->buttons(['menu' => __('bot.buttons.continue'), 'human' => __('bot.buttons.human')])));
    }

    /** What the driver should do now, sent without being asked: a photo has been read. */
    public function showCurrent(WhatsAppConversation $conversation): void
    {
        $this->inItsLanguage($conversation, fn () => $this->messenger->reply($conversation, $this->current(new Chat($conversation))));
    }

    /** @param Closure(): mixed $then */
    public function inItsLanguage(WhatsAppConversation $conversation, Closure $then): void
    {
        Language::speak(Language::of($conversation), $then);
    }

    private function reply(Chat $chat, Incoming $incoming, bool $wasQuiet): ?Reply
    {
        if ($incoming->type === 'phone' && $incoming->phone) {
            return $this->current($this->shared($chat, $incoming->phone));
        }

        // Someone with a WhatsApp username, whose number we do not see: one button shares it.
        if (! $chat->conversation->phone_e164) {
            return Reply::askPhone(__('bot.share_phone'));
        }

        $user = $chat->user();

        if ($incoming->button === 'human' || ($user && ! $user->isPhoneUser())) {
            return Help::person($chat, $user?->suspended_at !== null && ! $user->isStaff() ? 'suspended' : 'asked');
        }

        if ($owner = $this->checkOwner($chat, $incoming, $wasQuiet)) {
            return $owner;
        }

        $sawLanguages = $chat->get('languages') !== null;

        if ($sawLanguages) {
            $chat->put('languages', null);
        }

        // Only shown: a half-written request goes on after the choice.
        if (Language::isAsked($chat->conversation, $incoming)) {
            $chat->put('languages', true);

            return Language::list($chat->conversation);
        }

        if ($incoming->type === 'button') {
            return $this->button($chat, (string) $incoming->button);
        }

        // The language is already the new one: the same step again.
        if (Language::chosen($chat->conversation, $incoming) !== null) {
            return $this->current($chat);
        }

        if (Navigation::isHome($incoming)) {
            return $this->button($chat, 'home');
        }

        if (Navigation::isBack($incoming)) {
            return $sawLanguages ? $this->current($chat) : $this->button($chat, match (true) {
                Quote::isOpen($chat->conversation) => 'quote.back',
                Factory::isOpen($chat->conversation) => 'fac.back',
                default => 'reg.back',
            });
        }

        if ($incoming->type === 'voice') {
            return Help::person($chat, 'voice');
        }

        foreach ($this->flows as $flow) {
            $reply = $flow->input($chat, $incoming);

            if ($reply !== false) {
                $chat->conversation->update(['misses' => 0]);

                return $reply;
            }
        }

        return $this->notUnderstood($chat, $incoming);
    }

    private function button(Chat $chat, string $id): ?Reply
    {
        $chat->conversation->update(['misses' => 0]);
        [$prefix, $rest] = explode('.', $id, 2) + [1 => ''];
        [$action, $value] = explode(':', $rest, 2) + [1 => ''];

        if ($prefix === 'home') {
            Navigation::leave($chat);

            return $this->current($chat);
        }

        // Back from "send the photo of this paper": the next photo is not that paper.
        if ($prefix === 'menu' && $chat->get('paper') !== null) {
            $chat->put('paper', null);
        }

        // They went on to something else: the next text is no answer to a half-written request.
        foreach (['quote' => 'quote', 'fac' => 'factory'] as $its => $note) {
            if (! in_array($prefix, [$its, 'code', 'menu', 'lang', 'guide'], true) && $chat->get($note) !== null) {
                $chat->put($note, null);
            }
        }

        foreach ($this->flows as $flow) {
            if ($flow->prefix() === $prefix) {
                $reply = $flow->button($chat, $action, $value);

                return $reply === false ? $this->current($chat->refresh()) : $reply;
            }
        }

        return $this->current($chat);
    }

    private function notUnderstood(Chat $chat, Incoming $incoming): Reply
    {
        if ($incoming->type === 'text' && Str::contains($incoming->text, (array) __('bot.words.human'), true)) {
            return Help::person($chat);
        }

        // On the road the trip is always the answer, and a person is one of its buttons.
        if ($chat->driver()?->liveTrip()) {
            return $this->current($chat);
        }

        // The first message of a chat is a greeting, not a mistake.
        $misses = $chat->conversation->misses + 1;
        $chat->conversation->update(['misses' => $misses >= 3 ? 0 : $misses]);

        return $misses >= 3 ? Help::person($chat, 'unclear') : $this->current($chat);
    }

    private function current(Chat $chat): Reply
    {
        foreach ($this->flows as $flow) {
            if ($reply = $flow->current($chat)) {
                return $reply;
            }
        }

        return Help::person($chat);
    }

    /** The old chat may have been deleted: the phone's own chat is the one that goes on. */
    private function shared(Chat $chat, string $phone): Chat
    {
        $merged = WhatsAppConversation::from($phone, $chat->conversation->whatsapp_user_id);
        $chat->conversation->exists = true;
        $chat->conversation->setRawAttributes([...$merged->getAttributes(), 'last_inbound_at' => $merged->fromDateTime(now())], true);
        $merged->update(['last_inbound_at' => now()]);

        return new Chat($chat->conversation);
    }

    /** Before the file opens again after months of silence: the last four digits of the national ID. */
    private function checkOwner(Chat $chat, Incoming $incoming, bool $wasQuiet): ?Reply
    {
        $number = (string) $chat->driver()?->privateDetails?->national_id;

        if ($wasQuiet && $number !== '') {
            $chat->put('owner', 0);

            return Reply::text(__('bot.owner.ask'))->buttons(['human' => __('bot.buttons.human')]);
        }

        $tries = $chat->get('owner');

        if ($tries === null) {
            return null;
        }

        if ($incoming->type === 'text' && $tries < 3 && hash_equals(substr($number, -4), Digits::number($incoming->text))) {
            $chat->put('owner', null);

            return $this->current($chat);
        }

        $chat->put('owner', $tries + 1);

        return $tries >= 2 ? Help::person($chat, 'owner') : Reply::text(__('bot.owner.wrong'))->buttons(['human' => __('bot.buttons.human')]);
    }
}
