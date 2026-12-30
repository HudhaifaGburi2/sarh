<?php

namespace App\WhatsApp\Bot;

use App\Drivers\DriverProfile;
use App\Drivers\HomeCountry;
use App\Drivers\Reading\DriverPapers;
use App\Enums\DriverDocument;
use App\Enums\DriverStatus;
use App\Enums\Governorate;
use App\Enums\ProductFamily;
use App\Enums\ReadingStatus;
use App\Enums\TruckBody;
use App\Models\Driver;
use App\Models\DriverReading;
use App\Models\Product;
use App\Support\Countries;
use App\WhatsApp\Incoming;
use App\WhatsApp\Reply;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Registration in the chat: the photo of the paper form, the rows that need the driver, what
 * they carry and where, then the optional papers. Where the driver is comes from their file
 * and the reading, so the app and the chat can be used in turn.
 */
final class Registration implements Flow
{
    private const FORM = DriverDocument::DriverForm;

    /** More doubts than this: a better photo is less work than the questions. */
    private const MANY = 4;

    /** Rows in one list; two more are for "more" and "back". */
    private const ROWS = 8;

    /** Shown first when everything does not fit in one message. */
    private const KEY_ROWS = ['full_name', 'birth_date', 'governorate', 'national_id', 'plate_number', 'plate_letter', 'plate_region_code', 'make', 'owner_name', 'chassis_no', 'registration_no', 'registration_expires_on', 'phone'];

    public function __construct(private readonly DriverProfile $profile, private readonly DriverPapers $papers, private readonly Photos $photos, private readonly SignInCode $code) {}

    public function prefix(): string
    {
        return 'reg';
    }

    public function current(Chat $chat): Reply
    {
        $driver = $chat->driver();

        if (! $driver) {
            // Nobody we know: a driver or a client. The form is only for the first.
            return $chat->get('as') === 'driver' ? $this->askForm(__('bot.form'), isNew: true) : self::welcome($chat);
        }

        if (! $driver->status->isEditable()) {
            return match ($driver->status) {
                DriverStatus::Approved => Reply::text(__('bot.approved_idle'))->buttons(['reg.papers' => __('bot.buttons.papers'), ...SignInCode::forDriver(), 'human' => __('bot.buttons.human')]),
                DriverStatus::Submitted => Reply::text(__('bot.submitted_wait'))->buttons(['reg.papers' => __('bot.buttons.papers'), ...SignInCode::forDriver(), 'human' => __('bot.buttons.human')]),
                default => Help::person($chat, 'suspended'),
            };
        }

        $reading = $this->reading($driver);

        return match (true) {
            $reading?->status === ReadingStatus::Queued && ! $reading->isStuck() => Reply::text(__('bot.reading')),
            $reading?->status === ReadingStatus::Check => $this->check($chat, $driver),
            $reading !== null && $reading->status !== ReadingStatus::Confirmed && ! $this->isPast($driver, $reading) => $this->notRead($chat, $driver, $reading),
            $driver->status === DriverStatus::Rejected => $this->sentBack($driver),
            default => $this->rest($chat, $driver),
        };
    }

    public function input(Chat $chat, Incoming $incoming): Reply|false|null
    {
        if ($incoming->type === 'photo') {
            return $this->photo($chat, $incoming);
        }

        $field = $chat->get('fix');

        if ($incoming->type !== 'text' || ! is_string($field) || $incoming->text === '') {
            return false;
        }

        $driver = $chat->driver();

        if (! $driver || $this->reading($driver)?->status !== ReadingStatus::Check) {
            $chat->put('fix', null);

            return false;
        }

        // Not an answer: they want a person, or came back to the chat.
        if (in_array($incoming->plain(), (array) __('bot.words.human'), true)) {
            return false;
        }

        if (in_array($incoming->plain(), (array) __('bot.words.hello'), true)) {
            return $this->ask($chat, $driver, [$field => $this->doubts($driver)[$field] ?? null]);
        }

        return $this->correct($chat, $driver, $field, mb_substr($incoming->text, 0, 190));
    }

    public function button(Chat $chat, string $action, string $value): Reply|false|null
    {
        if ($action === 'blank') {
            return Reply::text(__('bot.blank_form'))->withImage(asset('bot/blank-form.png'))->buttons(Navigation::back('menu'));
        }

        $driver = $chat->driver();

        if ($action === 'back') {
            return $this->back($chat, $driver);
        }

        if ($action === 'form' && ! $driver) {
            return $this->register($chat, $value);
        }

        if (! $driver || $driver->status === DriverStatus::Suspended) {
            return $this->current($chat);
        }

        $checking = $this->reading($driver)?->status === ReadingStatus::Check && $driver->status->isEditable();

        return match (true) {
            $action === 'papers' => $this->askPaper($chat, $driver, $value),
            $action === 'paper' => $this->paper($chat, $driver, ...explode(':', $value, 2)),
            $action === 'skip' => $this->skip($chat, $driver, $value),
            // Loads and trips have something to say to an approved driver.
            $driver->status === DriverStatus::Approved => false,
            $action === 'fix' && $value === '' && $driver->status === DriverStatus::Rejected && ! $checking => $this->askAgain($chat),
            $checking && $action === 'right' => $this->confirm($chat, $driver),
            $checking && $action === 'wrong' => $this->rows($chat, $driver, max(0, (int) $value)),
            $checking && $action === 'type' => $this->ask($chat, $driver, $this->doubts($driver)),
            $checking && $action === 'fix' && array_key_exists($value, $this->values($driver)) => $this->ask($chat, $driver, [$value => null]),
            $checking && $action === 'keep' && array_key_exists($value, $this->values($driver)) => $this->correct($chat, $driver, $value, $this->values($driver)[$value]),
            $checking && $action === 'empty' && array_key_exists($value, $this->values($driver)) => $this->correct($chat, $driver, $value, ''),
            $action === 'send' && $driver->status->isEditable() => $this->next($chat),
            $action === 'from' && $driver->status->isEditable() => $this->from($chat, $driver, $value),
            $action === 'body' && $driver->status->isEditable() => $this->body($chat, $value),
            $action === 'carry' && $driver->status->isEditable() => $this->carries($chat, $driver, $value),
            $action === 'go' && $driver->status->isEditable() => $this->goes($chat, $driver, $value),
            default => $this->current($chat),
        };
    }

    /** To the question before, of what the driver carries and where. From anything else it is where they are now. */
    private function back(Chat $chat, ?Driver $driver): Reply|false
    {
        $answered = $driver?->status->isEditable() ? array_find(['carry', 'body'], fn (string $note): bool => $chat->get($note) !== null) : null;

        if ($answered !== null) {
            $chat->put($answered, null);

            return $this->current($chat);
        }

        Navigation::leave($chat);

        return false;
    }

    private function skip(Chat $chat, Driver $driver, string $key): Reply|false
    {
        $chat->forgetPhoto($key);
        $chat->put('paper', null);

        return $driver->status === DriverStatus::Approved ? false : $this->current($chat);
    }

    // The form ------------------------------------------------------------------

    /** The photo stays whatever happened. A new one is asked for only when that can help; otherwise staff read it. */
    private function notRead(Chat $chat, Driver $driver, DriverReading $reading): Reply
    {
        if (! $reading->needsStaff()) {
            return $this->askForm(__($reading->reason === DriverReading::NOT_THIS_PAPER ? 'bot.not_the_form' : 'bot.not_read'));
        }

        $missing = DriverProfile::blocking($driver);

        // Staff have written the rows into the file.
        if (array_diff($missing, ['work']) === []) {
            return $this->rest($chat, $driver);
        }

        if (! $chat->conversation->needs_person_at) {
            $chat->conversation->update(['needs_person_at' => now()]);
        }

        // Meanwhile the driver answers what is not on the form.
        return in_array('work', $missing, true) ? $this->askWork($chat, $driver)->after(__('bot.read_by_staff'))
            : $this->code->with($chat, Reply::text(__('bot.read_by_staff'))->buttons(['human' => __('bot.buttons.human')]), asDriver: true);
    }

    private function askAgain(Chat $chat): Reply
    {
        $chat->put('paper', null);

        return $this->askForm(__('bot.send_form_again'));
    }

    /** The details were typed in the app after a photo that was not read, or staff have decided since. */
    private function isPast(Driver $driver, DriverReading $reading): bool
    {
        return $driver->status === DriverStatus::Rejected
            ? (bool) $driver->reviewed_at?->gt($reading->updated_at)
            : array_diff(DriverProfile::blocking($driver), ['work']) === [];
    }

    /** Selling comes first. Only numbers from the countries of our drivers are offered to register (ADR 0022). */
    private static function welcome(Chat $chat): Reply
    {
        $quote = ['buy.quote' => __('bot.buttons.quote')];

        return $chat->mayBeDriver()
            // WhatsApp shows three buttons, so the guide (ADR 0033), the other language, and a factory of Iraq (ADR 0031), are words to write.
            ? Reply::text(implode("\n\n", [__('bot.welcome'), __('bot.guide.offer'), ...Factory::isOffered($chat) ? [__('bot.factory.offer')] : [], __('bot.other_language')]))->branded()
                ->buttons([...$quote, 'buy.driver' => __('bot.buttons.register'), 'human' => __('bot.buttons.sales')])
            // Abroad they are here for a quotation. Sales is offered with its number (ADR 0027).
            : Reply::text(__('bot.welcome'))->branded()->buttons([...$quote, ...$chat->isOfferedSales() ? ['human' => __('bot.buttons.sales')] : Guide::open(), ...Language::button()]);
    }

    /** A photo from someone who has not said that they are a driver: it may be anything, and nobody has agreed to have it read. */
    private function isForm(Chat $chat, Incoming $incoming): ?Reply
    {
        if (! $chat->mayBeDriver()) {
            return Help::person($chat, 'photo');
        }

        $isAsked = $chat->get('album') > now()->subMinute()->timestamp;
        $key = $chat->keepPhoto($incoming);
        $chat->put('album', now()->timestamp);

        // An album comes as many messages: one question is enough.
        return $isAsked ? null : Reply::text(__('bot.is_form'))
            ->buttons(["reg.form:{$key}" => __('bot.buttons.is_form'), 'buy.quote' => __('bot.buttons.quote'), 'human' => __('bot.buttons.sales')]);
    }

    private function register(Chat $chat, string $key): ?Reply
    {
        $chat->put('as', 'driver');
        $chat->put('album', null);
        $photo = $chat->photo($key);
        $driver = $photo === null ? null : $chat->openFile();

        if (! $driver) {
            return $this->current($chat);
        }

        $chat->forgetPhoto($key);
        $reply = $this->form($chat, $driver, (string) $photo);
        $next = array_key_first((array) $chat->get('photos'));

        // The rest of the album: ask what the next one is.
        return $reply ?? ($next === null ? null : $this->askPaper($chat, $driver, substr((string) $next, 1)));
    }

    /** @param bool $isNew they have sent nothing yet: the way back is the main menu, which has the quotation too */
    private function askForm(string $text, bool $isNew = false): Reply
    {
        return Reply::text($text)->withImage(asset('bot/form-example.png'))
            ->buttons(['reg.blank' => __('bot.buttons.no_form'), 'human' => __('bot.buttons.human'), ...$isNew ? Navigation::home() : ['buy.quote' => __('bot.buttons.buyer')]]);
    }

    private function photo(Chat $chat, Incoming $incoming): ?Reply
    {
        if (! $chat->driver() && $chat->get('as') !== 'driver') {
            return $this->isForm($chat, $incoming);
        }

        $driver = $chat->openFile();

        if (! $driver) {
            return Help::person($chat);
        }

        if ($driver->status === DriverStatus::Suspended) {
            return $this->current($chat);
        }

        // The driver named the paper first.
        if ($named = $chat->expected()) {
            $chat->put('paper', null);

            return $this->paper($chat, $driver, $named->value, $chat->keepPhoto($incoming));
        }

        if (! $this->wantsForm($driver)) {
            return $this->askPaper($chat, $driver, $chat->keepPhoto($incoming), $incoming->id);
        }

        $this->photos->busy($incoming->id);

        return $this->form($chat, $driver, (string) $incoming->mediaId);
    }

    /** The next photo is the form. Otherwise it is one of the optional papers, or the form again: ask which. */
    private function wantsForm(Driver $driver): bool
    {
        $reading = $this->reading($driver);

        // Drivers send all their papers at once: only the first photo is the form.
        if (! $driver->status->isEditable() || ($reading?->status === ReadingStatus::Queued && ! $reading->isStuck())) {
            return false;
        }

        return match (true) {
            // Sent back: the corrected form is what we asked for.
            $driver->status === DriverStatus::Rejected, $reading === null => true,
            $reading->status === ReadingStatus::Check => count($this->doubts($driver)) >= self::MANY,
            default => $reading->status !== ReadingStatus::Confirmed && ! $reading->needsStaff(),
        };
    }

    /** The message before it (bot.form, bot.is_form) says what sending the photo agrees to. */
    private function form(Chat $chat, Driver $driver, string $mediaId): ?Reply
    {
        $chat->put('fix', null);

        return $this->save($driver, self::FORM, $mediaId, function () use ($chat, $driver): ?Reply {
            $chat->put('reading', true);
            $this->papers->request($driver, self::FORM);

            // TellDriver answers when the photo has been read.
            return null;
        });
    }

    /** @param callable(): ?Reply $then */
    private function save(Driver $driver, DriverDocument $paper, string $mediaId, callable $then): ?Reply
    {
        return $this->photos->bring($mediaId, function (string $path) use ($driver, $paper): void {
            $this->papers->guard($driver, $paper, true);
            $this->profile->saveDocument($driver, $paper, $path);
        }) ?? $then();
    }

    private function check(Chat $chat, Driver $driver): Reply
    {
        $doubts = $this->doubts($driver);

        if ($doubts === []) {
            $chat->put('fix', null);

            return $this->summary($driver);
        }

        // On a Syrian's form the Iraqi rows are empty or look wrong. Someone whose rows fit is not asked.
        if ($driver->country_iso3 === HomeCountry::IRAQ && ! $chat->get('from') && count(array_intersect(HomeCountry::IRAQI_ROWS, array_keys($doubts))) > 1) {
            return Reply::text(__('bot.from'))->buttons(array_combine(
                array_map(fn (string $country): string => "reg.from:{$country}", HomeCountry::ALL), array_map(Countries::name(...), HomeCountry::ALL),
            ));
        }

        return count($doubts) >= self::MANY && ! $chat->get('fix')
            ? Reply::text(trans_choice('bot.many_doubts', count($doubts), ['count' => count($doubts)]))
                ->buttons(['reg.type' => __('bot.buttons.type'), 'human' => __('bot.buttons.human')])
            : $this->ask($chat, $driver, $doubts);
    }

    private function from(Chat $chat, Driver $driver, string $country): Reply
    {
        if (in_array($country, HomeCountry::ALL, true)) {
            $this->profile->saveCountry($driver, $country);
            $chat->refresh()->put('from', true);
            $chat->put('fix', null);
        }

        return $this->current($chat);
    }

    /**
     * One question: the first of the rows given.
     *
     * @param  array<string, string|null>  $doubts  field => what is wrong
     */
    private function ask(Chat $chat, Driver $driver, array $doubts): Reply
    {
        $field = array_key_first($doubts);

        if ($field === null) {
            return $this->summary($driver);
        }

        $chat->put('fix', $field);
        $value = $this->values($driver)[$field] ?? '';
        $rule = $this->errors($driver)[$field] ?? null;
        $isTaken = ($doubts[$field] ?? null) === __('driver.errors.taken');
        $lines = [
            '*'.$this->label($field).'*',
            // The app's sentences speak of a list and of WhatsApp; here is neither.
            $isTaken ? __('bot.taken') : ($field === 'governorate' && filled($doubts[$field] ?? '') ? __('bot.which_governorate') : $doubts[$field] ?? ''),
            $value === '' ? '' : __('bot.written', ['value' => $this->show($field, $value)]),
            __(str_ends_with($field, '_date') || str_ends_with($field, '_on') ? 'bot.write_date' : 'bot.write_right'),
        ];

        return Reply::text(implode("\n", array_filter($lines, filled(...))))->asPrivate()->buttons(array_filter([
            "reg.keep:{$field}" => $value !== '' && $rule === null ? __('bot.buttons.keep') : '',
            "reg.empty:{$field}" => $value === '' && $this->papers->isOptional($driver, self::FORM, $field) ? __('bot.buttons.empty') : '',
            // They chose this row themselves: back is the list of rows.
            'reg.wrong' => $this->doubts($driver) === [] ? __('bot.buttons.back') : '',
            'human' => __('bot.buttons.human'),
        ]));
    }

    private function correct(Chat $chat, Driver $driver, string $field, string $value): Reply
    {
        $error = $this->papers->correct($driver, self::FORM, $field, $value);
        $driver = $chat->refresh()->driver() ?? $driver;

        if ($error === __('driver.errors.taken')) {
            return Help::person($chat, 'taken');
        }

        if ($error !== null) {
            return $this->ask($chat, $driver, [$field => $error]);
        }

        $chat->put('fix', null);
        $doubts = $this->doubts($driver);

        return $doubts === [] ? $this->summary($driver) : $this->ask($chat, $driver, $doubts);
    }

    private function summary(Driver $driver): Reply
    {
        $lines = [];

        foreach ($this->values($driver) as $field => $value) {
            if ($value !== '') {
                $lines[$field] = $this->label($field).': '.$this->show($field, $value);
            }
        }

        $text = fn (array $lines, string $end = ''): string => __('bot.check')."\n\n".implode("\n", $lines).$end;

        // A message with buttons has a limit; the rest is behind "there is a mistake".
        if (mb_strlen($text($lines)) > Reply::TEXT) {
            $lines = array_intersect_key($lines, array_flip(self::KEY_ROWS));
            $text = fn (array $lines): string => __('bot.check')."\n\n".implode("\n", $lines)."\n\n".__('bot.check_more');
        }

        return Reply::text($text($lines))->asPrivate()->buttons(['reg.right' => __('bot.buttons.right'), 'reg.wrong' => __('bot.buttons.wrong')]);
    }

    /** All rows of the form to choose from, eight at a time. */
    private function rows(Chat $chat, Driver $driver, int $page): Reply
    {
        // A text now is no answer to the question before.
        $chat->put('fix', null);
        $all = collect($this->values($driver));
        $rows = $all->slice($page * self::ROWS, self::ROWS)->mapWithKeys(fn (string $value, string $field): array => ["reg.fix:{$field}" => [$this->label($field), $this->show($field, $value)]]);

        if ($all->count() > ($page + 1) * self::ROWS) {
            $rows->put('reg.wrong:'.($page + 1), [__('bot.more_rows'), '']);
        }

        // To the page before, or to the summary.
        $rows->put($page > 0 ? 'reg.wrong:'.($page - 1) : 'menu', [__('bot.buttons.back'), '']);

        return Reply::text(__('bot.which_row'))->asPrivate()->list(__('bot.buttons.choose'), $rows->all());
    }

    private function confirm(Chat $chat, Driver $driver): Reply
    {
        try {
            $this->papers->confirm($driver, self::FORM, []);
        } catch (ValidationException $e) {
            $errors = array_map(fn (array $messages): string => $messages[0], $e->errors());

            return in_array(__('driver.errors.taken'), $errors, true) ? Help::person($chat, 'taken') : $this->ask($chat, $driver, $errors);
        }

        return $this->next($chat->refresh());
    }

    // What they carry, where they go, and sending ---------------------------------

    /** After a step in the chat: the next question, or the file is sent to staff. */
    private function next(Chat $chat): Reply
    {
        $driver = $chat->driver();

        if (! $driver || ! $driver->status->isEditable() || DriverProfile::blocking($driver) !== []) {
            return $driver?->status === DriverStatus::Rejected ? $this->rest($chat, $driver) : $this->current($chat);
        }

        $this->profile->submit($driver);

        return $this->code->with($chat, Reply::text(__('bot.submitted'))->buttons(['reg.papers' => __('bot.buttons.papers')]), asDriver: true);
    }

    private function rest(Chat $chat, Driver $driver): Reply
    {
        $missing = DriverProfile::blocking($driver);

        // Something other than the last step is open: the form is the shortest way to it.
        if (array_diff($missing, ['work']) !== []) {
            return $this->askForm(__('bot.form'));
        }

        if ($missing !== []) {
            return $this->askWork($chat, $driver);
        }

        // Filled in with the app: only the driver sends it.
        return Reply::text(__('bot.ready'))->buttons(['reg.send' => __('bot.buttons.send'), 'human' => __('bot.buttons.human')]);
    }

    private function askWork(Chat $chat, Driver $driver): Reply
    {
        // The form does not say it. A Syrian truck is always a flatbed, and a shared one is not this driver's to change.
        if ($chat->get('body') === null && $driver->country_iso3 === HomeCountry::IRAQ && $driver->vehicle?->drivers()->count() === 1) {
            return Reply::text(__('bot.body'))->buttons(['reg.body:tank' => TruckBody::Tank->getLabel(), 'reg.body:flatbed' => TruckBody::Flatbed->getLabel()]);
        }

        return $chat->get('carry') === null ? $this->askCarries($chat->get('body') !== null) : $this->askGoes();
    }

    private function body(Chat $chat, string $body): Reply
    {
        $chat->put('body', TruckBody::tryFrom($body)?->value);

        return $this->current($chat);
    }

    private function askCarries(bool $canGoBack): Reply
    {
        return Reply::text(__('bot.carries'))->list(__('bot.buttons.choose'), ['reg.carry:all' => __('bot.all_products'),
            ...collect(ProductFamily::sold())->mapWithKeys(fn (ProductFamily $family): array => ["reg.carry:{$family->value}" => $family->getLabel()]), ...$canGoBack ? Navigation::back('reg.back') : []]);
    }

    private function carries(Chat $chat, Driver $driver, string $family): Reply
    {
        // A row of an old list is asked again.
        $chat->put('carry', $family === 'all' ? 'all' : ProductFamily::tryFromSold($family)?->value);

        return $this->current($chat);
    }

    private function askGoes(): Reply
    {
        return Reply::text(__('bot.goes'))->choices(['reg.go:in' => __('bot.buttons.inside'), 'reg.go:out' => __('bot.buttons.outside'), 'reg.go:both' => __('bot.buttons.both'), ...Navigation::back('reg.back')]);
    }

    private function goes(Chat $chat, Driver $driver, string $where): Reply
    {
        $all = (array) config('sarh.driver_countries');
        $family = ProductFamily::tryFromSold($chat->get('carry'));

        $this->profile->saveWork($driver, [
            'carries' => array_column($family ? [$family] : ProductFamily::sold(), 'value'),
            'products' => ($family?->products() ?? Product::query()->published())->pluck('id')->all(),
            'countries' => match ($where) {
                'in' => ['IRQ'],
                'out' => array_values(array_diff($all, ['IRQ'])),
                default => $all,
            },
            'body' => $chat->get('body'),
        ]);
        $chat->put('carry', null);
        $chat->put('body', null);

        return $this->next($chat->refresh());
    }

    private function sentBack(Driver $driver): Reply
    {
        return Reply::text(__('bot.sent_back', ['reason' => (string) $driver->rejection_reason]))
            ->buttons(['reg.fix' => __('bot.buttons.fix'), 'human' => __('bot.buttons.human')]);
    }

    // The optional papers ---------------------------------------------------------

    /** @param string $key of the photo they sent, or empty: they choose first and send it next */
    private function askPaper(Chat $chat, Driver $driver, string $key = '', string $messageId = ''): Reply
    {
        $isWaiting = $chat->photo($key) !== null;

        // Back from "send the photo of this paper".
        if (! $isWaiting && $chat->get('paper') !== null) {
            $chat->put('paper', null);
        }

        $end = $isWaiting ? ":{$key}" : '';

        $papers = collect(DriverDocument::cases())
            ->filter(fn (DriverDocument $paper): bool => $paper->isRequired() ? $isWaiting && $driver->status->isEditable()
                : DriverProfile::canAdd($driver, $paper) && ($driver->document($paper) === null || DriverProfile::isEnding($driver, $paper)))
            // The form again comes last: it is the rare one.
            ->sortBy(fn (DriverDocument $paper): int => (int) $paper->isRequired())
            ->mapWithKeys(fn (DriverDocument $paper): array => ["reg.paper:{$paper->value}{$end}" => [__("bot.papers.{$paper->value}"), $paper->getLabel()]]);

        if ($papers->isEmpty()) {
            $chat->forgetPhoto($key);

            return Reply::text(__('bot.papers_done'))->buttons([...$this->toTrip($driver) ?: Navigation::home(), 'human' => __('bot.buttons.human')]);
        }

        return Reply::text(__($isWaiting ? 'bot.which_paper' : 'bot.choose_paper'))->to($messageId)
            ->list(__('bot.buttons.choose'), [...$papers->all(), "reg.skip{$end}" => __('bot.buttons.not_now')]);
    }

    private function paper(Chat $chat, Driver $driver, string $name, string $key = ''): ?Reply
    {
        $paper = DriverDocument::tryFrom($name);
        $isForm = $paper === self::FORM;

        if (! $paper || ($isForm && ($key === '' || ! $driver->status->isEditable()))) {
            return $this->current($chat);
        }

        $photo = $chat->photo($key);

        // Tapped twice, or a photo from so long ago that we have dropped it.
        if ($key !== '' && $photo === null) {
            return match (true) {
                $isForm => $this->current($chat),
                $driver->document($paper) !== null => $this->saved($driver, $paper),
                default => Reply::text(__('bot.photo_again')),
            };
        }

        if (! $isForm && ! DriverProfile::canAdd($driver, $paper)) {
            return $this->current($chat);
        }

        // The paper was named before the photo.
        if ($photo === null) {
            $chat->expect($paper);

            return Reply::text(__('bot.send_paper', ['paper' => $paper->getLabel()]))->buttons(Navigation::back('reg.papers'));
        }

        $isEnding = DriverProfile::isEnding($driver, $paper);
        $reply = $isForm ? $this->form($chat, $driver, $photo) : $this->save($driver, $paper, $photo, function () use ($chat, $driver, $paper, $isEnding): Reply {
            $this->papers->request($driver, $paper);
            $driver = $chat->refresh()->driver() ?? $driver;

            return $driver->status->isEditable() ? $this->current($chat)->after(__('bot.paper_saved', ['paper' => $paper->getLabel()])) : $this->saved($driver, $paper, $isEnding);
        });
        // Only now: when Meta was busy, the same tap is handled again.
        $chat->forgetPhoto($key);

        return $reply;
    }

    private function saved(Driver $driver, DriverDocument $paper, bool $isNewDate = false): Reply
    {
        return Reply::text(__($isNewDate ? 'bot.paper_renewed' : 'bot.paper_saved', ['paper' => $paper->getLabel()]))
            ->buttons([...$this->toTrip($driver), 'reg.papers' => __('bot.buttons.papers')]);
    }

    /** @return array<string, string> someone on the road goes back to their trip with one tap */
    private function toTrip(Driver $driver): array
    {
        $trip = $driver->status === DriverStatus::Approved ? $driver->liveTrip() : null;

        return $trip ? ["trip.show:{$trip->tracking_no}" => __('bot.buttons.my_trip')] : [];
    }

    // What was read ---------------------------------------------------------------

    private function reading(Driver $driver): ?DriverReading
    {
        return $driver->readings->firstWhere('document', self::FORM);
    }

    /** @return array<string, string> */
    private function values(Driver $driver): array
    {
        return $this->reading($driver)->values ?? [];
    }

    /** @return array<string, string> field => what is wrong, by the rules alone */
    private function errors(Driver $driver): array
    {
        return $this->profile->paperErrors($driver, self::FORM, $this->values($driver));
    }

    /** @return array<string, string> field => what is wrong or was not clear */
    private function doubts(Driver $driver): array
    {
        /** @var list<array{name: string, value: string, problem: string|null}> $fields */
        $fields = $this->papers->forDriver($driver)[self::FORM->value]['fields'] ?? [];

        return collect($fields)->whereNotNull('problem')->pluck('problem', 'name')->all();
    }

    private function label(string $field): string
    {
        return __('bot.rows.'.$field);
    }

    /** As the driver would write it; codes and numbers keep their direction inside Arabic. */
    private function show(string $field, string $value): string
    {
        if ($value === '') {
            return '';
        }

        if ($field === 'governorate') {
            return Governorate::tryFrom($value)?->getLabel() ?? $value;
        }

        if ((str_ends_with($field, '_date') || str_ends_with($field, '_on')) && preg_match('/^\d{4}-\d\d-\d\d$/', $value)) {
            $value = Carbon::parse($value)->format('d/m/Y');
        }

        return "\u{2068}{$value}\u{2069}";
    }
}
