<?php

namespace App\WhatsApp\Bot;

use App\Drivers\DriverProfile;
use App\Drivers\Reading\DriverPapers;
use App\Enums\DriverDocument;
use App\Enums\DriverStatus;
use App\Enums\Governorate;
use App\Enums\ReadingStatus;
use App\Models\Driver;
use App\Models\DriverReading;
use App\Models\Product;
use App\Models\ProductCategory;
use App\WhatsApp\Gateway;
use App\WhatsApp\GatewayError;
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

    /** Shown first when everything does not fit in one message. */
    private const KEY_ROWS = ['full_name', 'birth_date', 'governorate', 'national_id', 'plate_number', 'plate_letter', 'plate_region_code', 'make', 'owner_name', 'chassis_no', 'registration_no', 'registration_expires_on', 'phone'];

    public function __construct(private readonly DriverProfile $profile, private readonly DriverPapers $papers, private readonly Gateway $gateway) {}

    public function prefix(): string
    {
        return 'reg';
    }

    public function current(Chat $chat): Reply
    {
        $driver = $chat->driver();

        if (! $driver) {
            return $this->askForm(__('bot.welcome'));
        }

        if (! $driver->status->isEditable()) {
            return match ($driver->status) {
                DriverStatus::Approved => Reply::text(__('bot.approved_idle'))->buttons(['reg.papers' => __('bot.buttons.papers'), 'human' => __('bot.buttons.human')]),
                DriverStatus::Submitted => Reply::text(__('bot.submitted_wait'))->buttons(['reg.papers' => __('bot.buttons.papers'), 'human' => __('bot.buttons.human')]),
                default => Help::person($chat, 'suspended'),
            };
        }

        $reading = $this->reading($driver);

        return match (true) {
            $reading?->status === ReadingStatus::Queued && ! $reading->isStuck() => Reply::text(__('bot.reading')),
            $reading?->status === ReadingStatus::Check => $this->check($chat, $driver),
            $reading !== null && $reading->status !== ReadingStatus::Confirmed => $this->notRead($chat, $reading),
            $driver->status === DriverStatus::Rejected => $this->sentBack($driver),
            default => $this->rest($chat, $driver),
        };
    }

    public function input(Chat $chat, Incoming $incoming): Reply|false|null
    {
        if ($incoming->type === 'photo') {
            return $this->photo($chat, (string) $incoming->mediaId, $incoming->id);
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

        return $this->correct($chat, $driver, $field, mb_substr($incoming->text, 0, 190));
    }

    public function button(Chat $chat, string $action, string $value): Reply|false|null
    {
        if ($action === 'blank') {
            return Reply::text(__('bot.blank_form'))->withImage(asset('bot/blank-form.png'));
        }

        $driver = $chat->driver();

        if (! $driver || $driver->status === DriverStatus::Suspended) {
            return $this->current($chat);
        }

        $checking = $this->reading($driver)?->status === ReadingStatus::Check && $driver->status->isEditable();

        return match (true) {
            $action === 'papers' => $this->askPaper($driver),
            $action === 'paper' => $this->paper($chat, $driver, DriverDocument::tryFrom($value)),
            $action === 'skip' => $this->skip($chat, $driver),
            // Loads and trips have something to say to an approved driver.
            $driver->status === DriverStatus::Approved => false,
            $action === 'fix' && $value === '' && $driver->status === DriverStatus::Rejected && ! $checking => $this->askForm(__('bot.send_form_again')),
            $checking && $action === 'right' => $this->confirm($chat, $driver),
            $checking && $action === 'wrong' => $this->rows($driver, max(0, (int) $value)),
            $checking && $action === 'type' => $this->ask($chat, $driver, $this->doubts($driver)),
            $checking && $action === 'fix' && array_key_exists($value, $this->values($driver)) => $this->ask($chat, $driver, [$value => null]),
            $checking && $action === 'keep' && array_key_exists($value, $this->values($driver)) => $this->correct($chat, $driver, $value, $this->values($driver)[$value]),
            $checking && $action === 'empty' && array_key_exists($value, $this->values($driver)) => $this->correct($chat, $driver, $value, ''),
            $action === 'send' && $driver->status->isEditable() => $this->next($chat),
            $action === 'carry' && $driver->status->isEditable() => $this->carries($chat, $driver, $value),
            $action === 'go' && $driver->status->isEditable() => $this->goes($chat, $driver, $value),
            default => $this->current($chat),
        };
    }

    private function skip(Chat $chat, Driver $driver): Reply|false
    {
        $this->forgetPhoto($chat);

        return $driver->status === DriverStatus::Approved ? false : $this->current($chat);
    }

    // The form ------------------------------------------------------------------

    /** The photo stays whatever happened. Without a reader today, staff read it. */
    private function notRead(Chat $chat, DriverReading $reading): Reply
    {
        if (in_array($reading->reason, ['not set up', 'limit reached'], true)) {
            $chat->conversation->update(['needs_person_at' => now()]);

            return Reply::text(__('bot.read_by_staff'))->buttons(['human' => __('bot.buttons.human')]);
        }

        return $this->askForm(__($reading->reason === 'not_this_paper' ? 'bot.not_the_form' : 'bot.not_read'));
    }

    private function askForm(string $text): Reply
    {
        return Reply::text($text)->withImage(asset('bot/form-example.png'))
            ->buttons(['reg.blank' => __('bot.buttons.no_form'), 'human' => __('bot.buttons.human')]);
    }

    private function photo(Chat $chat, string $mediaId, string $messageId): ?Reply
    {
        $driver = $chat->openFile();

        if (! $driver) {
            return Help::person($chat);
        }

        if ($driver->status === DriverStatus::Suspended) {
            return $this->current($chat);
        }

        // The driver named the paper first.
        $named = DriverDocument::tryFrom((string) $chat->get('paper'));

        if ($named) {
            $chat->put('paper', null);
            $chat->put('photo', $mediaId);

            return $this->paper($chat, $driver, $named);
        }

        // After the form is sent, a photo is one of the optional papers: ask which.
        if (! $driver->status->isEditable() || $this->reading($driver)?->status === ReadingStatus::Confirmed && $driver->status === DriverStatus::Draft) {
            $chat->put('photo', $mediaId);

            return $this->askPaper($driver);
        }

        $chat->put('fix', null);

        try {
            $this->gateway->typing($messageId);
        } catch (GatewayError) {
            // A courtesy only.
        }

        // The welcome message says what sending the photo agrees to.
        return $this->save($chat, $driver, self::FORM, $mediaId, function () use ($chat, $driver): ?Reply {
            $chat->put('reading', true);
            $this->papers->request($driver, self::FORM);

            // TellDriver answers when the photo has been read.
            return null;
        });
    }

    /** @param callable(): ?Reply $then */
    private function save(Chat $chat, Driver $driver, DriverDocument $paper, string $mediaId, callable $then): ?Reply
    {
        $path = null;

        try {
            $path = $this->gateway->download($mediaId);
            $this->papers->guard($driver, $paper, true);
            $this->profile->saveDocument($driver, $paper, $path);
        } catch (GatewayError $e) {
            if ($e->retry) {
                throw $e;
            }

            report($e);

            return Reply::text(__('bot.photo_again'));
        } catch (ValidationException) {
            return Reply::text(__('bot.photo_again'));
        } finally {
            if ($path !== null) {
                @unlink($path);
            }
        }

        return $then();
    }

    private function check(Chat $chat, Driver $driver): Reply
    {
        $doubts = $this->doubts($driver);

        if ($doubts === []) {
            $chat->put('fix', null);

            return $this->summary($driver);
        }

        return count($doubts) >= self::MANY && ! $chat->get('fix')
            ? Reply::text(trans_choice('bot.many_doubts', count($doubts), ['count' => count($doubts)]))
                ->buttons(['reg.type' => __('bot.buttons.type'), 'human' => __('bot.buttons.human')])
            : $this->ask($chat, $driver, $doubts);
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
        $lines = [
            '*'.$this->label($field).'*',
            $doubts[$field] ?? '',
            $value === '' ? '' : __('bot.written', ['value' => $this->show($field, $value)]),
            __(str_ends_with($field, '_date') || str_ends_with($field, '_on') ? 'bot.write_date' : 'bot.write_right'),
        ];

        return Reply::text(implode("\n", array_filter($lines, filled(...))))->asPrivate()->buttons(array_filter([
            "reg.keep:{$field}" => $value !== '' && $rule === null ? __('bot.buttons.keep') : '',
            "reg.empty:{$field}" => $value === '' && $this->papers->isOptional($driver, self::FORM, $field) ? __('bot.buttons.empty') : '',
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

    /** All rows of the form to choose from, nine at a time. */
    private function rows(Driver $driver, int $page): Reply
    {
        $all = collect($this->values($driver));
        $rows = $all->slice($page * 9, 9)->mapWithKeys(fn (string $value, string $field): array => ["reg.fix:{$field}" => [$this->label($field), $this->show($field, $value)]]);

        if ($all->count() > ($page + 1) * 9) {
            $rows->put('reg.wrong:'.($page + 1), [__('bot.more_rows'), '']);
        }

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

        return Reply::text(__('bot.submitted'))->buttons(['reg.papers' => __('bot.buttons.papers')]);
    }

    private function rest(Chat $chat, Driver $driver): Reply
    {
        $missing = DriverProfile::blocking($driver);

        // Something other than the last step is open: the form is the shortest way to it.
        if (array_diff($missing, ['work']) !== []) {
            return $this->askForm(__('bot.welcome'));
        }

        if ($missing !== []) {
            return $chat->get('carry') === null && $this->categories() !== [] ? $this->askCarries() : $this->askGoes();
        }

        // Filled in with the app: only the driver sends it.
        return Reply::text(__('bot.ready'))->buttons(['reg.send' => __('bot.buttons.send'), 'human' => __('bot.buttons.human')]);
    }

    private function askCarries(): Reply
    {
        return Reply::text(__('bot.carries'))->list(__('bot.buttons.choose'), ['reg.carry:all' => __('bot.all_products'), ...array_combine(
            array_map(fn (int $id): string => "reg.carry:{$id}", array_keys($this->categories())), $this->categories(),
        )]);
    }

    private function carries(Chat $chat, Driver $driver, string $category): Reply
    {
        $chat->put('carry', $category === 'all' || array_key_exists((int) $category, $this->categories()) ? $category : null);

        return $this->current($chat);
    }

    private function askGoes(): Reply
    {
        return Reply::text(__('bot.goes'))->buttons(['reg.go:in' => __('bot.buttons.inside'), 'reg.go:out' => __('bot.buttons.outside'), 'reg.go:both' => __('bot.buttons.both')]);
    }

    private function goes(Chat $chat, Driver $driver, string $where): Reply
    {
        $all = (array) config('sarh.driver_countries');
        $category = $chat->get('carry') ?? 'all';

        $this->profile->saveWork($driver, [
            'products' => Product::query()->published()->when($category !== 'all', fn ($query) => $query->where('category_id', (int) $category))->pluck('id')->all(),
            'countries' => match ($where) {
                'in' => ['IRQ'],
                'out' => array_values(array_diff($all, ['IRQ'])),
                default => $all,
            },
        ]);
        $chat->put('carry', null);

        return $this->next($chat->refresh());
    }

    /** @return array<int, string> product families with something published: id => name */
    private function categories(): array
    {
        return ProductCategory::query()->published()->ordered()->whereHas('products', fn ($query) => $query->published())->limit(9)->get()
            ->mapWithKeys(fn (ProductCategory $category): array => [$category->id => $category->localized('name')->text])->all();
    }

    private function sentBack(Driver $driver): Reply
    {
        return Reply::text(__('bot.sent_back', ['reason' => (string) $driver->rejection_reason]))
            ->buttons(['reg.fix' => __('bot.buttons.fix'), 'human' => __('bot.buttons.human')]);
    }

    // The optional papers ---------------------------------------------------------

    private function askPaper(Driver $driver): Reply
    {
        $papers = collect(DriverDocument::cases())
            ->reject(fn (DriverDocument $paper): bool => $paper->isRequired() || ! DriverProfile::canAdd($driver, $paper) || $driver->document($paper) !== null)
            ->mapWithKeys(fn (DriverDocument $paper): array => ["reg.paper:{$paper->value}" => [__("bot.papers.{$paper->value}"), $paper->getLabel()]]);

        return $papers->isEmpty() ? Reply::text(__('bot.papers_done'))
            : Reply::text(__('bot.which_paper'))->list(__('bot.buttons.choose'), [...$papers->all(), 'reg.skip' => __('bot.buttons.not_now')]);
    }

    private function paper(Chat $chat, Driver $driver, ?DriverDocument $paper): ?Reply
    {
        if (! $paper || $paper->isRequired() || ! DriverProfile::canAdd($driver, $paper)) {
            return $this->current($chat);
        }

        $photo = $chat->get('photo');

        // The paper was named before the photo.
        if (! is_string($photo)) {
            $chat->put('paper', $paper->value);

            return Reply::text(__('bot.send_paper', ['paper' => $paper->getLabel()]));
        }

        $this->forgetPhoto($chat);

        return $this->save($chat, $driver, $paper, $photo, function () use ($chat, $driver, $paper): Reply {
            $this->papers->request($driver, $paper);
            $driver = $chat->refresh()->driver() ?? $driver;

            return $driver->status === DriverStatus::Draft ? $this->current($chat)
                : Reply::text(__('bot.paper_saved', ['paper' => $paper->getLabel()]))->buttons(['reg.papers' => __('bot.buttons.papers')]);
        });
    }

    private function forgetPhoto(Chat $chat): Chat
    {
        $chat->put('photo', null);

        return $chat;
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
