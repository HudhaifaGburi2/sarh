<?php

namespace App\WhatsApp\Bot;

use App\Enums\BitumenGrade;
use App\Enums\ProductFamily;
use App\Models\PackingType;
use App\Models\Product;
use App\Models\QuoteRequest;
use App\Models\WhatsAppConversation;
use App\PhoneLogin\PhoneAccount;
use App\Quotes\ConfirmOnWhatsApp;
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

    /** Grades in one list; four rows are for "more", "not sure", "back" and "main menu". */
    private const PAGE = 6;

    /** The questions in their order, each with the answers it gives. "Back" forgets those of the question before (ADR 0027). */
    private const STEPS = [
        'product' => ['family', 'product', 'grade', 'packing'], 'grade' => ['product', 'grade', 'packing'], 'tons' => ['tons'], 'packing' => ['packing'],
        'country' => ['country'], 'place' => ['place'], 'check' => ['check'], 'company' => ['company'], 'name' => [], 'send' => [],
    ];

    /** The number of a request (ADR 0027), as people type it: small letters, any dash or none. */
    private const REFERENCE = '/\b(?:(QR)[\s\p{Pd}_]*(\d{8})[\s\p{Pd}_]*(\d{4,})|(SO)[\s\p{Pd}_]*(\d{8})[\s\p{Pd}_]*([A-Z]{3})[\s\p{Pd}_]*(\d{6,})[\s\p{Pd}_]*(O))\b/u';

    private const MAX_TONS = 10_000_000;

    public function __construct(private readonly SubmitQuote $submit, private readonly ConfirmOnWhatsApp $confirm, private readonly SignInCode $code) {}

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
        // They come from the website with the number of the request they sent there, or ask about one from here.
        if ($incoming->type === 'text' && preg_match(self::REFERENCE, mb_strtoupper(Digits::latin($incoming->text)), $found)) {
            return $this->byNumber($chat, implode('-', array_filter(array_slice($found, 1), filled(...))));
        }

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

    public function button(Chat $chat, string $action, string $value): Reply|false
    {
        if ($action === 'start') {
            return $this->start($chat);
        }

        $draft = $this->draft($chat);

        // Back from a request that is no longer open is the main menu.
        if ($action === 'back') {
            return $draft === null ? false : $this->back($chat, $draft);
        }

        if ($draft === null) {
            // An old list. The product they tapped still counts.
            $reply = $this->start($chat);

            return match (true) {
                $this->draft($chat) === null => $reply,
                $action === 'family' => $this->family($chat, $value),
                $action === 'grade' => $this->grade($chat, $value),
                $action === 'product' => $this->product($chat, $value),
                default => $reply,
            };
        }

        return match (true) {
            $action === 'family' => $this->family($chat, $value),
            $action === 'grade' => $this->grade($chat, $value),
            $action === 'products' && $draft['step'] === 'grade' => $this->grades($draft, max(0, (int) $value)),
            $action === 'product' => $this->product($chat, $value),
            $action === 'packing' && $draft['step'] === 'packing' && $this->packings($draft)->has($value) => $this->next($chat, ['packing' => $value]),
            $action === 'country' && $draft['step'] === 'country' && Countries::exists($value) => $this->next($chat, ['country' => $value]),
            $action === 'later' && $draft['step'] === 'place' => $this->next($chat, ['place' => '']),
            $action === 'send' && $draft['step'] === 'check' => $this->next($chat, ['check' => true]),
            default => $this->ask($chat),
        };
    }

    /** What the request says is shown only to the phone it was sent with, and to their company; anyone else gets a person. */
    private function byNumber(Chat $chat, string $reference): Reply
    {
        $chat->put('quote', null);
        $theirs = Merchant::quote($chat, $reference);
        $phone = (string) $chat->conversation->phone_e164;
        // A colleague's request is shown, but only the phone that sent it proves its number.
        $quote = $theirs && $theirs->phone_e164 !== $phone ? $theirs : ($this->confirm)($reference, $phone);

        if (! $quote) {
            return Help::person($chat);
        }

        $chat->put('as', null);

        // Their first message after sending it on the website; everyone else asks how it stands.
        if ($quote->namesDeliveryCountry() || ! $quote->wasChanged('whatsapp_opened_at')) {
            return MerchantCards::request($quote);
        }

        return $this->code->with($chat, $quote->latestOffer ? MerchantCards::request($quote)
            : Reply::text(__('bot.quote.sent', ['reference' => $quote->reference])."\n\n".self::about($quote))->branded()->buttons(self::afterwards($quote)), asDriver: false);
    }

    /** What was asked for, a line for each answer. */
    public static function about(QuoteRequest $quote): string
    {
        $country = Countries::name($quote->country_iso3, Language::spoken());

        return self::rows([
            'product' => $quote->productName() ?: __('account.general_request'),
            'tons' => rtrim(rtrim(number_format((float) $quote->quantity_mt, 2), '0'), '.').' '.__('ui.units.mt'),
            'packing' => PackingType::byKey()->get((string) $quote->packing_key)?->localized('name')->text,
            ...$quote->namesDeliveryCountry() ? ['to' => implode(__('bot.quote.comma'), array_filter([$quote->destination_port, $country]))] : ['to' => $quote->destination_port, 'country' => $country],
        ]);
    }

    private function typed(Chat $chat, string $step, string $text): Reply
    {
        return match ($step) {
            'product', 'grade' => match (true) {
                ($grade = BitumenGrade::named($text)) !== null => $this->grade($chat, $grade->value),
                ($family = ProductFamily::named($text)) !== null => $this->family($chat, $family->value),
                $step === 'product' => $this->again($chat, 'product'),
                default => $this->ask($chat),
            },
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
        if ($id === 'any') {
            return isset($this->draft($chat)['family']) ? $this->next($chat, ['product' => 0, 'packing' => null]) : $this->ask($chat);
        }

        $product = Product::query()->published()->with('category')->find((int) $id);

        // Taken from the list a moment ago: show what there is now.
        return $product === null ? $this->next($chat, []) : $this->next($chat, ['family' => $product->category?->family?->value, 'product' => $product->id, 'grade' => null, 'packing' => null]);
    }

    private function family(Chat $chat, string $family): Reply
    {
        $family = ProductFamily::tryFromSold($family);

        return $family === null ? $this->ask($chat) : $this->next($chat, ['family' => $family->value, 'product' => null, 'grade' => null, 'packing' => null]);
    }

    /** Bitumen under the name of their market. It is always our 60/70, so a grade of that name in the catalogue is meant. */
    private function grade(Chat $chat, string $grade): Reply
    {
        if (! ProductFamily::Bitumen->isSold() || ($grade !== 'any' && BitumenGrade::tryFrom($grade) === null)) {
            return $this->ask($chat);
        }

        $product = ProductFamily::Bitumen->products()->where('grade_code', BitumenGrade::Astm->code())->ordered()->value('id');

        return $this->next($chat, ['family' => ProductFamily::Bitumen->value, 'grade' => $grade, 'product' => (int) $product, 'packing' => null]);
    }

    /** @param array<string, mixed> $answer */
    private function next(Chat $chat, array $answer): Reply
    {
        $before = $this->draft($chat) ?? [];
        $draft = [...$before, ...$answer];
        // Not every question is asked of everyone: only those are gone back to.
        $draft['asked'] = array_values(array_unique([...$before['asked'] ?? [], $before['step'] ?? 'product']));
        $draft['step'] = $this->step($chat, $draft);
        $draft['at'] = now()->timestamp;
        $chat->put('quote', $draft);

        return $draft['step'] === 'send' ? $this->send($chat, (string) $chat->user()?->name) : $this->ask($chat);
    }

    /**
     * The question before this one, without its answer. Before the first there is the main menu.
     *
     * @param  array<string, mixed>  $draft
     */
    private function back(Chat $chat, array $draft): Reply|false
    {
        $order = array_keys(self::STEPS);
        $now = array_search($draft['step'], $order, true);

        foreach (array_reverse(array_slice($order, 0, (int) $now)) as $step) {
            if (! in_array($step, $draft['asked'] ?? [], true)) {
                continue;
            }

            $earlier = array_diff_key($draft, array_flip(self::STEPS[$step]));
            $earlier['step'] = $this->step($chat, $earlier);

            // A question that another product does not need is passed over.
            if (array_search($earlier['step'], $order, true) < $now) {
                $chat->put('quote', [...$earlier, 'at' => now()->timestamp]);

                return $this->ask($chat);
            }
        }

        $chat->put('quote', null);

        return false;
    }

    /**
     * The first question without an answer.
     *
     * @param  array<string, mixed>  $draft
     */
    private function step(Chat $chat, array $draft): string
    {
        $user = $chat->user();
        $isKnown = $chat->merchants()->isNotEmpty();

        return match (true) {
            // A request without a grade needs its family, one that is still sold; an old list can name a grade outside them.
            self::familyOf($draft) === null && ! ($draft['product'] ?? 0) => 'product',
            ! isset($draft['product']) && (self::familyOf($draft) === ProductFamily::Bitumen || self::familyOf($draft)?->products()->exists()) => 'grade',
            ! isset($draft['tons']) => 'tons',
            ! isset($draft['packing']) && $this->packings($draft)->count() > 1 => 'packing',
            ! isset($draft['country']) => 'country',
            ! isset($draft['place']) => 'place',
            ! isset($draft['check']) => 'check',
            ! isset($draft['company']) && ! $isKnown => 'company',
            ! $user || $user->name === $user->phone_e164 => 'name',
            default => 'send',
        };
    }

    private function ask(Chat $chat): Reply
    {
        $draft = $this->draft($chat) ?? [];
        $text = fn (string $key): Reply => Reply::text(__("bot.quote.{$key}"));
        $ways = self::ways();

        return match ($draft['step'] ?? 'product') {
            'grade' => self::familyOf($draft) === ProductFamily::Bitumen ? $this->bitumen($chat) : $this->grades($draft),
            'tons', 'company' => $text($draft['step'])->buttons($ways),
            'packing' => $text('packing')->list(__('bot.buttons.choose'), $this->packings($draft)
                ->mapWithKeys(fn (PackingType $type): array => ["quote.packing:{$type->key}" => $type->localized('name')->text])->merge($ways)->all()),
            // Their own country first: most buy for where they are.
            'country' => $text('country')->list(__('bot.buttons.choose'), collect([Countries::fromAlpha2($chat->conversation->country()), ...(array) config('sarh.driver_countries')])->filter()->unique()->take(Reply::MAX_ROWS - count($ways))
                ->mapWithKeys(fn (string $country): array => ["quote.country:{$country}" => Countries::name($country, Language::spoken())])->merge($ways)->all()),
            'place' => $text('place')->buttons(['quote.later' => __('bot.buttons.later'), ...$ways]),
            'check' => Reply::text(__('bot.quote.check')."\n\n".$this->summary($draft)."\n\n".__('bot.quote.consent'))
                ->buttons(['quote.send' => __('bot.buttons.right'), ...Navigation::back('quote.back'), 'quote.start' => __('bot.buttons.again')]),
            'name', 'send' => $text('name')->buttons($ways),
            default => $text('product')->choices([...collect(ProductFamily::sold())->mapWithKeys(fn (ProductFamily $family): array => ["quote.family:{$family->value}" => $family->getLabel()]), ...Navigation::home()]),
        };
    }

    /** @return array<string, string> the two ways out of a question */
    private static function ways(): array
    {
        return [...Navigation::back('quote.back'), ...Navigation::home()];
    }

    private function again(Chat $chat, string $step): Reply
    {
        return $this->ask($chat)->after(__("bot.quote.{$step}_wrong"));
    }

    private function bitumen(Chat $chat): Reply
    {
        $language = Language::spoken();
        $rows = collect(BitumenGrade::for(Countries::fromAlpha2($chat->conversation->country()), $language))->mapWithKeys(fn (BitumenGrade $grade): array => [
            "quote.grade:{$grade->value}" => [$grade->title($language), implode(' · ', array_filter([$grade->standard(), Countries::name($grade->country(), $language)]))],
        ]);

        return Reply::text(__('bot.quote.standard'))->list(__('bot.buttons.choose'), $rows->put('quote.grade:any', [__('bot.quote.any_grade'), ''])->merge(self::ways())->all());
    }

    /** @param array<string, mixed> $draft */
    private function grades(array $draft, int $page = 0): Reply
    {
        $family = self::familyOf($draft) ?? ProductFamily::Sulfur;
        $all = $family->products()->ordered()->get();
        $rows = $all->slice($page * self::PAGE, self::PAGE)->mapWithKeys(function (Product $product): array {
            $name = $product->localized('name')->text;

            // A long name is cut in the row and stands whole below it.
            return ["quote.product:{$product->id}" => [$name, mb_strlen($name) > Reply::ROW ? $name : (string) $product->standard]];
        });

        if ($all->count() > ($page + 1) * self::PAGE) {
            $rows->put('quote.products:'.($page + 1), [__('bot.quote.more'), '']);
        }

        // On a later page "back" is the page before.
        $ways = [...Navigation::back($page > 0 ? 'quote.products:'.($page - 1) : 'quote.back'), ...Navigation::home()];

        return Reply::text(__('bot.quote.grade', ['product' => $family->getLabel()]))->list(__('bot.buttons.choose'), $rows->put('quote.product:any', [__('bot.quote.any_grade'), ''])->merge($ways)->all());
    }

    private function send(Chat $chat, string $name): Reply
    {
        $draft = $this->draft($chat) ?? [];
        $phone = (string) $chat->conversation->phone_e164;
        $user = PhoneAccount::open($phone);

        if (! $user) {
            return Help::person($chat);
        }

        $product = ($draft['product'] ?? 0) ? Product::query()->published()->find($draft['product']) : null;
        $company = $chat->merchants()->first();
        $quote = ($this->submit)([
            'customer_name' => $name,
            'company' => $draft['company'] ?? $company->name ?? $name,
            'country_iso3' => $draft['country'],
            'destination_port' => $draft['place'] ?: null,
            'phone_e164' => $phone,
            'quantity_mt' => $draft['tons'],
            'packing_key' => $draft['packing'] ?? $this->packings($draft)->keys()->first(),
        ], $product, $product?->cardImage(), null, self::chosen($draft, app()->getLocale()), self::familyOf($draft));

        $chat->put('quote', null);
        RateLimiter::hit(self::limit($chat), 86400);
        // The request becomes theirs, and the company named in it their account.
        $chat->refresh()->merchants();

        return $this->code->with($chat, Reply::text(__('bot.quote.sent', ['reference' => $quote->reference]))->branded()
            ->buttons(self::afterwards($quote)), asDriver: false);
    }

    /** @return array<string, string> with the number come its status and talking to sales: there is a request to talk about now */
    private static function afterwards(QuoteRequest $quote): array
    {
        return ["buy.request:{$quote->reference}" => __('bot.buttons.follow'), 'human' => __('bot.buttons.sales'), ...Navigation::home()];
    }

    /** @param array<string, mixed> $draft */
    private function summary(array $draft): string
    {
        $product = self::chosen($draft, Language::spoken())['name'] ?? (($draft['product'] ?? 0) ? Product::query()->find($draft['product'])?->localized('name')->text : null);
        $packing = $this->packings($draft);
        $packing = $packing->get($draft['packing'] ?? '') ?? ($packing->count() === 1 ? $packing->first() : null);

        return self::rows([
            'product' => $product ?? __('account.general_request'),
            'tons' => rtrim(rtrim(number_format((float) $draft['tons'], 2), '0'), '.').' '.__('ui.units.mt'),
            'packing' => $packing?->localized('name')->text,
            'to' => implode(__('bot.quote.comma'), array_filter([$draft['place'], Countries::name($draft['country'], Language::spoken())])),
        ]);
    }

    /** @param array<string, string|null> $rows */
    private static function rows(array $rows): string
    {
        return collect($rows)->filter()->map(fn (string $value, string $key): string => __("bot.quote.rows.{$key}").': '.$value)->implode("\n");
    }

    /**
     * @param  array<string, mixed>  $draft
     * @return Collection<string, PackingType> what the grade comes in, or every kind that suits the family
     */
    private function packings(array $draft): Collection
    {
        $product = ($draft['product'] ?? 0) ? Product::query()->find($draft['product']) : null;

        $family = self::familyOf($draft);

        return collect($product?->packingTypes() ?? PackingType::byKey()->filter(fn (PackingType $type): bool => $family === null || $family->comesIn($type->key))->values())
            ->keyBy('key')->take(Reply::MAX_ROWS - count(self::ways()));
    }

    /**
     * What they asked for in words, where the catalogue does not say it: a family, or our bitumen under the name of their market.
     *
     * @param  array<string, mixed>  $draft
     * @return array{name?: string, standard?: string}
     */
    private static function chosen(array $draft, string $locale): array
    {
        $family = self::familyOf($draft);
        $grade = BitumenGrade::tryFrom((string) ($draft['grade'] ?? ''));

        if ($family === null || (! isset($draft['grade']) && $draft['product'])) {
            return [];
        }

        if ($family !== ProductFamily::Bitumen) {
            return ['name' => $family->label($locale)];
        }

        $name = $family->label($locale).' '.BitumenGrade::Astm->code();

        return $grade === null ? ['name' => $name] : [
            'name' => $grade->code() === BitumenGrade::Astm->code() ? $name : "{$name} ({$grade->title($locale)})",
            'standard' => $grade->standard(),
        ];
    }

    /** @param array<string, mixed> $draft */
    private static function familyOf(array $draft): ?ProductFamily
    {
        return ProductFamily::tryFromSold($draft['family'] ?? '');
    }

    /** @return array<string, mixed>|null */
    private function draft(Chat $chat): ?array
    {
        return self::isOpen($chat->conversation) ? $chat->get('quote') : null;
    }

    /** "500", "٥٠٠ طن" or "1,000 tons"; null for anything else. */
    private static function tons(string $text): ?string
    {
        $number = Digits::number(trim((string) preg_replace('/\s*(أ?طنا?|اطنان|أطنان|تەن|تۆن|tons?|tonnes?|mt|t|公?吨|टन|টন|ตัน|tấn|тонн?а?ы?|т)\.?$/iu', '', $text)));

        return preg_match('/^\d{1,8}(\.\d{1,2})?$/', $number) && $number > 0 && $number <= self::MAX_TONS ? $number : null;
    }

    private static function limit(Chat $chat): string
    {
        return 'quote:chat:'.$chat->conversation->id;
    }
}
