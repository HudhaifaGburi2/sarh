<?php

namespace App\WhatsApp\Bot;

use App\Models\PackingType;
use App\Models\Product;
use App\Models\WhatsAppConversation;
use App\PhoneLogin\PhoneAccount;
use App\Quotes\SubmitQuote;
use App\Support\Countries;
use App\Support\Digits;
use App\WhatsApp\Incoming;
use App\WhatsApp\Reply;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * A quotation request in the chat (ADR 0021): the questions of the website's form that sales cannot do without,
 * one in each message. Sending it opens the client's account, because WhatsApp has proved the phone.
 */
final class Quote implements Flow
{
    /** A request that was left half-written is forgotten after this long. */
    private const HOURS = 2;

    /** Products in one list; two rows are for "more" and "something else". */
    private const PAGE = 8;

    private const MAX_TONS = 10_000_000;

    public function __construct(private readonly SubmitQuote $submit, private readonly SignInCode $code) {}

    public function prefix(): string
    {
        return 'quote';
    }

    /** Someone is in the middle of a request: what they write is an answer. */
    public static function isOpen(WhatsAppConversation $conversation): bool
    {
        return ($conversation->state['quote']['at'] ?? 0) > now()->subHours(self::HOURS)->timestamp;
    }

    /** The next text is the name of a company or a person. */
    public static function asksName(WhatsAppConversation $conversation): bool
    {
        return self::isOpen($conversation) && in_array($conversation->state['quote']['step'], ['company', 'name'], true);
    }

    /** They were asked for the country, and this is one. */
    public static function namesCountry(WhatsAppConversation $conversation, string $text): bool
    {
        return self::isOpen($conversation) && $conversation->state['quote']['step'] === 'country' && Countries::find($text, Language::of($conversation)) !== null;
    }

    /** The question that waits for an answer. */
    public function current(Chat $chat): ?Reply
    {
        return $this->draft($chat) === null ? null : $this->ask($chat);
    }

    public function start(Chat $chat): Reply
    {
        if (RateLimiter::tooManyAttempts(self::limit($chat), (int) config('sarh.whatsapp.quotes_per_day'))) {
            $chat->put('quote', null);

            return Help::person($chat, 'many_quotes');
        }

        // Whoever asks for a price is here as a client, also when they are a driver too.
        $chat->put('as', null);
        $chat->put('quote', ['step' => 'product', 'at' => now()->timestamp]);

        return $this->ask($chat);
    }

    public function input(Chat $chat, Incoming $incoming): Reply|false
    {
        $draft = $this->draft($chat);

        if ($draft === null) {
            return false;
        }

        // A photo is a driver's paper, or a question for a person.
        if ($incoming->type !== 'text') {
            $chat->put('quote', null);

            return false;
        }

        if ($incoming->text === '' || in_array($incoming->plain(), (array) __('bot.words.human'), true)) {
            return false;
        }

        if (in_array($incoming->plain(), (array) __('bot.words.hello'), true)) {
            return $this->ask($chat);
        }

        return $this->typed($chat, $draft['step'], Str::squish($incoming->text));
    }

    public function button(Chat $chat, string $action, string $value): Reply
    {
        if ($action === 'start') {
            return $this->start($chat);
        }

        $draft = $this->draft($chat);

        if ($draft === null) {
            // An old list. The product they tapped still counts.
            $reply = $this->start($chat);

            return $action === 'product' && $this->draft($chat) !== null ? $this->product($chat, $value) : $reply;
        }

        return match (true) {
            $action === 'products' => $this->products(max(0, (int) $value)),
            $action === 'product' => $this->product($chat, $value),
            $action === 'packing' && $draft['step'] === 'packing' && $this->packings($draft)->has($value) => $this->next($chat, ['packing' => $value]),
            $action === 'country' && $draft['step'] === 'country' && Countries::exists($value) => $this->next($chat, ['country' => $value]),
            $action === 'later' && $draft['step'] === 'place' => $this->next($chat, ['place' => '']),
            $action === 'send' && $draft['step'] === 'check' => $this->next($chat, ['check' => true]),
            default => $this->ask($chat),
        };
    }

    private function typed(Chat $chat, string $step, string $text): Reply
    {
        return match ($step) {
            'tons' => ($tons = self::tons($text)) === null ? $this->again($chat, 'tons') : $this->next($chat, ['tons' => $tons]),
            'country' => ($country = Countries::find($text, Language::spoken())) === null ? $this->again($chat, 'country') : $this->next($chat, ['country' => $country]),
            'place' => $this->next($chat, ['place' => mb_substr($text, 0, 120)]),
            'company' => $this->next($chat, ['company' => mb_substr($text, 0, 160)]),
            'name' => $this->send($chat, mb_substr($text, 0, 120)),
            // A list or a button is waited for.
            default => $this->ask($chat),
        };
    }

    private function product(Chat $chat, string $id): Reply
    {
        $product = $id === 'other' ? 0 : Product::query()->published()->whereKey((int) $id)->value('id');

        // Taken from the list a moment ago: show what there is now.
        return $product === null ? $this->products() : $this->next($chat, ['product' => (int) $product, 'packing' => null]);
    }

    /** @param array<string, mixed> $answer */
    private function next(Chat $chat, array $answer): Reply
    {
        $draft = [...$this->draft($chat) ?? [], ...$answer];
        $user = $chat->user();
        $isKnown = $chat->merchants()->isNotEmpty();

        $draft['step'] = match (true) {
            ! isset($draft['product']) => 'product',
            ! isset($draft['tons']) => 'tons',
            ! isset($draft['packing']) && $this->packings($draft)->count() > 1 => 'packing',
            ! isset($draft['country']) => 'country',
            ! isset($draft['place']) => 'place',
            ! isset($draft['check']) => 'check',
            ! isset($draft['company']) && ! $isKnown => 'company',
            ! $user || $user->name === $user->phone_e164 => 'name',
            default => 'send',
        };
        $draft['at'] = now()->timestamp;
        $chat->put('quote', $draft);

        return $draft['step'] === 'send' ? $this->send($chat, (string) $user?->name) : $this->ask($chat);
    }

    private function ask(Chat $chat): Reply
    {
        $draft = $this->draft($chat) ?? [];
        $text = fn (string $key): Reply => Reply::text(__("bot.quote.{$key}"));

        return match ($draft['step'] ?? 'product') {
            'tons' => $text('tons'),
            'packing' => $text('packing')->list(__('bot.buttons.choose'), $this->packings($draft)
                ->mapWithKeys(fn (PackingType $type): array => ["quote.packing:{$type->key}" => $type->localized('name')->text])->all()),
            // Their own country first: most buy for where they are.
            'country' => $text('country')->list(__('bot.buttons.choose'), collect([Countries::fromAlpha2($chat->conversation->country()), ...(array) config('sarh.driver_countries')])->filter()->unique()
                ->mapWithKeys(fn (string $country): array => ["quote.country:{$country}" => Countries::name($country, Language::spoken())])->all()),
            'place' => $text('place')->buttons(['quote.later' => __('bot.buttons.later')]),
            'check' => Reply::text(__('bot.quote.check')."\n\n".$this->summary($draft)."\n\n".__('bot.quote.consent'))
                ->buttons(['quote.send' => __('bot.buttons.right'), 'quote.start' => __('bot.buttons.again'), 'human' => __('bot.buttons.sales')]),
            'company' => $text('company'),
            'name', 'send' => $text('name'),
            default => $this->products(),
        };
    }

    private function again(Chat $chat, string $step): Reply
    {
        return $this->ask($chat)->after(__("bot.quote.{$step}_wrong"));
    }

    private function products(int $page = 0): Reply
    {
        $all = Product::query()->published()->ordered()->get();
        $rows = $all->slice($page * self::PAGE, self::PAGE)->mapWithKeys(function (Product $product): array {
            $name = $product->localized('name')->text;

            // A long name is cut in the row and stands whole below it.
            return ["quote.product:{$product->id}" => [$name, mb_strlen($name) > Reply::ROW ? $name : (string) $product->standard]];
        });

        if ($all->count() > ($page + 1) * self::PAGE) {
            $rows->put('quote.products:'.($page + 1), [__('bot.quote.more'), '']);
        }

        return Reply::text(__('bot.quote.product'))->list(__('bot.buttons.choose'), $rows->put('quote.product:other', [__('bot.quote.other'), ''])->all());
    }

    private function send(Chat $chat, string $name): Reply
    {
        $draft = $this->draft($chat) ?? [];
        $phone = (string) $chat->conversation->phone_e164;
        $user = PhoneAccount::open($phone);

        if (! $user) {
            return Help::person($chat);
        }

        $product = $draft['product'] ? Product::query()->published()->find($draft['product']) : null;
        $company = $chat->merchants()->first();
        $quote = ($this->submit)([
            'customer_name' => $name,
            'company' => $draft['company'] ?? $company->name ?? $name,
            'country_iso3' => $draft['country'],
            'destination_port' => $draft['place'] ?: null,
            'phone_e164' => $phone,
            'quantity_mt' => $draft['tons'],
            'packing_key' => $draft['packing'] ?? $this->packings($draft)->keys()->first(),
        ], $product, $product?->cardImage(), null);

        $chat->put('quote', null);
        RateLimiter::hit(self::limit($chat), 86400);
        // The request becomes theirs, and the company named in it their account.
        $chat->refresh()->merchants();

        return $this->code->with($chat, Reply::text(__('bot.quote.sent', ['reference' => $quote->reference]))->branded()
            ->buttons(['buy.requests' => __('bot.buttons.requests'), 'human' => __('bot.buttons.sales')]), asDriver: false);
    }

    /** @param array<string, mixed> $draft */
    private function summary(array $draft): string
    {
        $product = $draft['product'] ? Product::query()->find($draft['product'])?->localized('name')->text : null;
        $packing = $this->packings($draft);
        $packing = $packing->get($draft['packing'] ?? '') ?? ($packing->count() === 1 ? $packing->first() : null);

        return collect([
            'product' => $product ?? __('account.general_request'),
            'tons' => rtrim(rtrim(number_format((float) $draft['tons'], 2), '0'), '.').' '.__('ui.units.mt'),
            'packing' => $packing?->localized('name')->text,
            'to' => implode(__('bot.quote.comma'), array_filter([$draft['place'], Countries::name($draft['country'], Language::spoken())])),
        ])->filter()->map(fn (string $value, string $key): string => __("bot.quote.rows.{$key}").': '.$value)->implode("\n");
    }

    /**
     * @param  array<string, mixed>  $draft
     * @return Collection<string, PackingType> what the product comes in, or every kind for a general request
     */
    private function packings(array $draft): Collection
    {
        $product = ($draft['product'] ?? 0) ? Product::query()->find($draft['product']) : null;

        return collect($product?->packingTypes() ?? PackingType::byKey()->values())->keyBy('key')->take(Reply::MAX_ROWS);
    }

    /** @return array<string, mixed>|null */
    private function draft(Chat $chat): ?array
    {
        return self::isOpen($chat->conversation) ? $chat->get('quote') : null;
    }

    /** "500", "٥٠٠ طن" or "1,000 tons"; null for anything else. */
    private static function tons(string $text): ?string
    {
        $number = Digits::number(trim((string) preg_replace('/\s*(أ?طنا?|اطنان|أطنان|tons?|tonnes?|mt|t|公?吨|टन|টন|ตัน|tấn|тонн?а?ы?|т)\.?$/iu', '', $text)));

        return preg_match('/^\d{1,8}(\.\d{1,2})?$/', $number) && $number > 0 && $number <= self::MAX_TONS ? $number : null;
    }

    private static function limit(Chat $chat): string
    {
        return 'quote:chat:'.$chat->conversation->id;
    }
}
