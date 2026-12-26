<?php

namespace App\WhatsApp\Bot;

use App\Enums\Governorate;
use App\Enums\OrganizationStatus;
use App\Enums\OrganizationType;
use App\Enums\Source;
use App\Models\WhatsAppConversation;
use App\Partners\RegisterCompany;
use App\Partners\Supplies;
use App\PhoneLogin\PhoneAccount;
use App\Support\MapLink;
use App\Support\Position;
use App\WhatsApp\Incoming;
use App\WhatsApp\Reply;
use Illuminate\Support\Str;

/**
 * A factory registers in the chat (ADR 0031): the questions of the website's form that we cannot do without, one in each
 * message. Only numbers of Iraq are told of it, because we load there. Its account opens once staff approve it.
 */
final class Factory implements Flow
{
    /** One that was left half-written is forgotten after this long: they may first have to ask where the place is. */
    private const HOURS = 24;

    /** The questions in their order. "Back" forgets the answer of the one before. */
    private const STEPS = ['name', 'supplies', 'governorate', 'place', 'person', 'check'];

    /** Where most of what we sell is made, first. Any other is written. */
    private const GOVERNORATES = [Governorate::Nineveh, Governorate::Basra, Governorate::Baghdad, Governorate::Saladin, Governorate::Kirkuk, Governorate::Anbar, Governorate::Erbil];

    public function __construct(private readonly RegisterCompany $register, private readonly SignInCode $code) {}

    public function prefix(): string
    {
        return 'fac';
    }

    public static function isOffered(Chat $chat): bool
    {
        return $chat->conversation->country() === 'IQ';
    }

    /** Someone is in the middle of it: what they write is an answer. */
    public static function isOpen(WhatsAppConversation $conversation): bool
    {
        return ($conversation->state['factory']['at'] ?? 0) > now()->subHours(self::HOURS)->timestamp;
    }

    /** The next text is the name of a factory or a person. */
    public static function asksName(WhatsAppConversation $conversation): bool
    {
        return self::isOpen($conversation) && in_array($conversation->state['factory']['step'], ['name', 'person'], true);
    }

    public function current(Chat $chat): ?Reply
    {
        if ($this->draft($chat) !== null) {
            return $this->ask($chat);
        }

        $user = $chat->user();

        // They wait for us. A driver or a merchant sees their own things meanwhile.
        return $user && ! $chat->driver() && $chat->get('as') === null && $chat->companies()->isEmpty() && RegisterCompany::of($user, OrganizationType::Manufacturer)?->status === OrganizationStatus::Pending
            ? Reply::text(__('bot.factory.waiting'))->buttons(['fac.start' => __('bot.buttons.fix'), 'buy.quote' => __('bot.buttons.quote'), 'human' => __('bot.buttons.sales')]) : null;
    }

    public function input(Chat $chat, Incoming $incoming): Reply|false
    {
        $draft = $this->draft($chat);

        if ($draft === null) {
            return $incoming->type === 'text' && self::isOffered($chat) && in_array($incoming->plain(), (array) __('bot.words.factory'), true) ? $this->start($chat) : false;
        }

        if ($incoming->type === 'location' && $incoming->location !== null && $draft['step'] === 'place') {
            return $this->place($chat, new Position(...$incoming->location));
        }

        // A photo is a driver's paper, or a question for a person.
        if ($incoming->type !== 'text') {
            $chat->put('factory', null);

            return false;
        }

        if ($incoming->text === '' || in_array($incoming->plain(), (array) __('bot.words.human'), true)) {
            return false;
        }

        if (in_array($incoming->plain(), (array) __('bot.words.hello'), true)) {
            return $this->ask($chat);
        }

        $text = Str::squish($incoming->text);

        return match ($draft['step']) {
            'name' => $this->next($chat, ['name' => mb_substr($text, 0, 160)]),
            'supplies' => $this->supplies($chat, $text),
            'governorate' => ($found = Governorate::fromText($text)) === null ? $this->ask($chat)->after(__('bot.factory.governorate_wrong')) : $this->next($chat, ['governorate' => $found->value]),
            'place' => $this->place($chat, MapLink::read($text)),
            'person' => $this->next($chat, ['person' => mb_substr($text, 0, 120)]),
            // A button is waited for.
            default => $this->ask($chat),
        };
    }

    public function button(Chat $chat, string $action, string $value): Reply|false
    {
        $draft = $this->draft($chat);

        if ($action === 'start' || ($draft === null && $action !== 'back')) {
            return self::isOffered($chat) ? $this->start($chat) : false;
        }

        // Back from one that is no longer open is the main menu.
        if ($draft === null) {
            return false;
        }

        return match (true) {
            $action === 'back' => $this->back($chat, $draft),
            $action === 'supply' && $draft['step'] === 'supplies' => $this->toggle($chat, $draft, (int) $value),
            $action === 'done' && $draft['step'] === 'supplies' && ($draft['chosen'] ?? []) !== [] => $this->next($chat, ['supplies' => $draft['chosen']]),
            $action === 'governorate' && $draft['step'] === 'governorate' && Governorate::tryFrom($value) !== null => $this->next($chat, ['governorate' => $value]),
            $action === 'later' && $draft['step'] === 'place' => $this->next($chat, ['place' => []]),
            $action === 'send' && $draft['step'] === 'check' => $this->send($chat, $draft),
            default => $this->ask($chat),
        };
    }

    private function start(Chat $chat): Reply|false
    {
        $user = $chat->user();

        // Approved: their work is on the website, and staff change what we know about them.
        if ($user && ! in_array(RegisterCompany::of($user, OrganizationType::Manufacturer)?->status, [null, OrganizationStatus::Pending], true)) {
            return false;
        }

        $chat->put('as', null);
        $chat->put('factory', ['step' => 'name', 'at' => now()->timestamp]);

        return $this->ask($chat);
    }

    /** Several in one message, as people write them. What the catalogue does not have is kept in their words. */
    private function supplies(Chat $chat, string $text): Reply
    {
        $named = Supplies::named($text);
        $parts = array_filter(preg_split('/[،,+\/]|\s+و\s*|\s+and\s+/u', $text) ?: []);

        return $this->next($chat, ['supplies' => $named, 'other' => count($parts) > count($named) || $named === [] ? mb_substr($text, 0, 300) : null]);
    }

    /** @param array<string, mixed> $draft */
    private function toggle(Chat $chat, array $draft, int $category): Reply
    {
        $chosen = $draft['chosen'] ?? [];

        if (Supplies::options()->has($category)) {
            $chosen = in_array($category, $chosen, true) ? array_values(array_diff($chosen, [$category])) : [...$chosen, $category];
        }

        $chat->put('factory', [...$draft, 'chosen' => $chosen, 'at' => now()->timestamp]);

        return $this->ask($chat);
    }

    private function place(Chat $chat, ?Position $place): Reply
    {
        return match (true) {
            $place === null => $this->ask($chat)->after(__('bot.factory.place_wrong')),
            ! RegisterCompany::isInIraq($place) => $this->ask($chat)->after(__('bot.factory.place_outside')),
            default => $this->next($chat, ['place' => [round($place->latitude, 6), round($place->longitude, 6)]]),
        };
    }

    /** @param array<string, mixed> $answer */
    private function next(Chat $chat, array $answer): Reply
    {
        $draft = [...$this->draft($chat) ?? [], ...$answer];
        $user = $chat->user();

        if (! isset($draft['person']) && $user && $user->name !== $user->phone_e164) {
            $draft['person'] = $user->name;
        }

        $draft['step'] = array_find(self::STEPS, fn (string $step): bool => ! isset($draft[$step])) ?? 'check';
        $chat->put('factory', [...$draft, 'at' => now()->timestamp]);

        return $this->ask($chat);
    }

    /**
     * The question before this one, without its answer. Before the first there is the main menu.
     *
     * @param  array<string, mixed>  $draft
     */
    private function back(Chat $chat, array $draft): Reply|false
    {
        $before = self::STEPS[(int) array_search($draft['step'], self::STEPS, true) - 1] ?? null;

        if ($before === null) {
            $chat->put('factory', null);

            return false;
        }

        $chat->put('factory', [...array_diff_key($draft, [$before => true, ...$before === 'supplies' ? ['other' => true] : []]), 'step' => $before, 'at' => now()->timestamp]);

        return $this->ask($chat);
    }

    private function ask(Chat $chat): Reply
    {
        $draft = $this->draft($chat) ?? ['step' => 'name'];
        $ways = [...Navigation::back('fac.back'), ...Navigation::home()];
        $chosen = $draft['chosen'] ?? [];

        return match ($draft['step']) {
            'supplies' => Reply::text(implode("\n\n", array_filter([__('bot.factory.supplies'), $chosen === [] ? null : __('bot.factory.chosen', ['products' => $this->names($chosen)])])))
                ->list(__('bot.buttons.choose'), [
                    ...$chosen === [] ? [] : ['fac.done' => __('bot.factory.done')],
                    ...Supplies::options()->take(Reply::MAX_ROWS - 3)->mapWithKeys(fn (string $name, int $id): array => ["fac.supply:{$id}" => (in_array($id, $chosen, true) ? '✅ ' : '').$name])->all(),
                    ...$ways,
                ]),
            'governorate' => Reply::text(__('bot.factory.governorate'))->list(__('bot.buttons.choose'), [
                ...collect(self::GOVERNORATES)->mapWithKeys(fn (Governorate $one): array => ["fac.governorate:{$one->value}" => $one->getLabel()])->all(), ...$ways,
            ]),
            'place' => Reply::text(__('bot.factory.place'))->buttons(['fac.later' => __('bot.buttons.later'), ...$ways]),
            'check' => Reply::text(__('bot.factory.check')."\n\n".$this->summary($draft)."\n\n".__('bot.factory.consent'))->asPrivate()
                ->buttons(['fac.send' => __('bot.buttons.right'), ...Navigation::back('fac.back'), 'fac.start' => __('bot.buttons.again')]),
            default => Reply::text(__("bot.factory.{$draft['step']}"))->buttons($ways),
        };
    }

    /** @param array<string, mixed> $draft */
    private function send(Chat $chat, array $draft): Reply
    {
        $user = PhoneAccount::open((string) $chat->conversation->phone_e164);

        if (! $user) {
            return Help::person($chat);
        }

        [$latitude, $longitude] = $draft['place'] + [null, null];
        // A product may have left the catalogue since they chose it.
        $supplies = array_values(array_intersect($draft['supplies'], Supplies::options()->keys()->all()));

        if ($supplies === [] && blank($draft['other'] ?? null)) {
            $chat->put('factory', [...array_diff_key($draft, ['supplies' => true, 'chosen' => true]), 'step' => 'supplies']);

            return $this->ask($chat);
        }

        ($this->register)($user, OrganizationType::Manufacturer, [
            'name' => $draft['name'], 'person' => $draft['person'], 'supplies' => $supplies, 'other' => $draft['other'] ?? null,
            'governorate' => $draft['governorate'], 'latitude' => $latitude, 'longitude' => $longitude,
        ], Source::WhatsApp);

        $chat->put('factory', null);

        return $this->code->with($chat->refresh(), Reply::text(__('bot.factory.sent'))->branded()->buttons(['human' => __('bot.buttons.sales'), ...Navigation::home()]), asDriver: false);
    }

    /** @param array<string, mixed> $draft */
    private function summary(array $draft): string
    {
        return collect([
            'name' => $draft['name'],
            'supplies' => implode(__('bot.quote.comma'), array_filter([$this->names($draft['supplies']), $draft['other'] ?? null])),
            'governorate' => Governorate::from($draft['governorate'])->getLabel(),
            'place' => __($draft['place'] === [] ? 'register.waiting.no_place' : 'register.fields.pinned'),
            'person' => $draft['person'],
        ])->map(fn (string $value, string $key): string => __("bot.factory.rows.{$key}").': '.$value)->implode("\n");
    }

    /** @param list<int> $categories */
    private function names(array $categories): string
    {
        return Supplies::options()->only($categories)->implode(__('bot.quote.comma'));
    }

    /** @return array<string, mixed>|null */
    private function draft(Chat $chat): ?array
    {
        return self::isOpen($chat->conversation) ? $chat->get('factory') : null;
    }
}
