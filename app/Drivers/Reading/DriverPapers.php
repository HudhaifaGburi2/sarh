<?php

namespace App\Drivers\Reading;

use App\Drivers\DriverLocked;
use App\Drivers\DriverProfile;
use App\Drivers\HomeCountry;
use App\Enums\DriverDocument;
use App\Enums\Governorate;
use App\Enums\ReadingStatus;
use App\Enums\TruckBody;
use App\Events\DriverPaperRead;
use App\Jobs\ReadDriverPaper;
use App\Models\Driver;
use App\Models\DriverReading;
use App\Models\User;
use App\Support\TypedDate;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Registration from photos (ADR 0010): the driver photographs the paper form and the licence,
 * the reader returns every field, and the driver is asked only about what is missing or wrong.
 * Nothing read reaches the driver's file before it passes the rules of the typed form. A form
 * without a doubt fills an empty file at once; the driver still sees it and may correct it.
 */
final class DriverPapers
{
    /** Which consent text the driver agreed to (lang: driver.paper.consent, bot.form, bot.is_form). Change it with the text. */
    public const CONSENT_VERSION = '2026-12-23';

    public function __construct(private readonly ReadingBudget $budget, private readonly DriverProfile $profile) {}

    /** Before the photo is stored. The form photo goes to the provider, so consent comes first. */
    public function guard(Driver $driver, DriverDocument $paper, bool $consent): void
    {
        if ($paper !== DriverDocument::DriverForm || ! $driver->status->isEditable()) {
            return;
        }

        if (! $consent && ! $driver->reading_consent_at) {
            throw ValidationException::withMessages(['consent' => __('driver.errors.consent')]);
        }

        if (! $driver->reading_consent_at) {
            $driver->update(['reading_consent_at' => now(), 'consent_at' => $driver->consent_at ?? now(), 'consent_version' => self::CONSENT_VERSION]);
        }
    }

    /** Queues the reading of the photo just stored. Only for drivers who agreed to it. */
    public function request(Driver $driver, DriverDocument $paper): void
    {
        $photo = $driver->document($paper);

        if (! $paper->isRead() || ! $driver->reading_consent_at || ! $photo) {
            return;
        }

        if (! $driver->status->isEditable() && ! DriverProfile::lacksLicence($driver, $paper)) {
            return;
        }

        // An earlier reading of this paper is dropped, with the values it held.
        $driver->readings()->where('document', $paper)->delete();
        $reading = $driver->readings()->create(['document' => $paper, 'media_id' => $photo->id]);

        if ($reason = $this->budget->take($driver)) {
            $this->notRead($reading, $reason);

            return;
        }

        ReadDriverPaper::dispatch($reading);
    }

    /** The reader's answer. A licence without a doubt goes straight into the file. */
    public function received(DriverReading $reading, PaperReading $answer): void
    {
        $values = $answer->values;

        if (array_key_exists('governorate', $values)) {
            $values['governorate'] = (Governorate::fromText($values['governorate']) ?? Governorate::fromText($values['address'] ?? ''))->value ?? '';
        }

        $reading->fill(['model' => $answer->model, 'input_tokens' => $answer->inputTokens, 'output_tokens' => $answer->outputTokens]);

        if (! $answer->found) {
            $this->notRead($reading, DriverReading::NOT_THIS_PAPER);

            return;
        }

        $reading->update(['status' => ReadingStatus::Check, 'values' => $values, 'problems' => $answer->problems]);
        $driver = $reading->driver;

        if ($reading->document === DriverDocument::DrivingLicence
            && ($driver->status->isEditable() || DriverProfile::lacksLicence($driver, $reading->document))
            && $answer->problems === [] && $this->profile->paperErrors($driver, $reading->document, $values) === []) {
            $this->confirm($driver, $reading->document, []);
        }

        if ($reading->document === DriverDocument::DriverForm) {
            $this->fill($driver, $reading);
        }

        DriverPaperRead::dispatch($reading);
    }

    /**
     * Every row passed both checks, the reader's and ours: the details are in the file before anyone
     * looks. What is there already is replaced only when the driver or our staff confirm it.
     */
    private function fill(Driver $driver, DriverReading $reading): void
    {
        if (! $driver->status->isEditable() || array_diff(DriverProfile::missingDetails($driver), ['work']) === [] || $this->doubts($driver, $reading) !== []) {
            return;
        }

        try {
            $this->profile->savePaper($driver, $reading->document, $reading->values ?? []);
        } catch (ValidationException) {
            // Another driver took one of the numbers in this moment. The question about it comes with the check.
        }
    }

    /** @return array<string, string> field => what is wrong or was not clear */
    public function doubts(Driver $driver, DriverReading $reading): array
    {
        return collect($this->fields($driver, $reading))->whereNotNull('problem')->pluck('problem', 'name')->all();
    }

    /** No answer. The form can be photographed again, or its rows typed; the licence's two rows are asked. */
    public function notRead(DriverReading $reading, string $reason): void
    {
        $reading->update($reading->document === DriverDocument::DrivingLicence
            ? ['status' => ReadingStatus::Check, 'reason' => $reason, 'values' => ['licence_no' => '', 'licence_class' => '', 'licence_expires_on' => ''], 'problems' => []]
            : ['status' => ReadingStatus::Failed, 'reason' => $reason]);

        DriverPaperRead::dispatch($reading);
    }

    /**
     * One row corrected in a conversation, where the app sends them all at the end. An unchanged
     * value means the driver looked and it is right.
     *
     * @return string|null what is still wrong with the row
     */
    public function correct(Driver $driver, DriverDocument $paper, string $field, string $value): ?string
    {
        $reading = $driver->readings()->where('document', $paper)->first();
        DriverLocked::unless($reading?->status === ReadingStatus::Check && array_key_exists($field, $reading->values ?? []));

        $value = trim($value);
        $value = match (true) {
            self::isDate($field) => TypedDate::parse($value) ?? $value,
            $field === 'governorate' => Governorate::tryFrom($value)->value ?? Governorate::fromText($value)->value ?? $value,
            default => $value,
        };
        $values = $reading->values ?? [];
        $changed = $values[$field] !== $value;

        $reading->update([
            'values' => [...$values, $field => $value],
            'problems' => Arr::except($reading->problems ?? [], $field),
            'corrected' => $changed ? array_values(array_unique([...$reading->corrected ?? [], $field])) : $reading->corrected,
        ]);

        return $this->profile->paperErrors($driver, $paper, $reading->values ?? [])[$field] ?? null;
    }

    /** Whether the row may stay empty. */
    public function isOptional(Driver $driver, DriverDocument $paper, string $field): bool
    {
        return ! array_key_exists($field, $this->profile->paperErrors($driver, $paper, [$field => '']));
    }

    /**
     * Our staff compared the form with its photo and confirm it instead of the driver.
     *
     * @param  array<string, mixed>  $values  field => value, as staff left them
     *
     * @throws ValidationException
     */
    public function confirmByStaff(Driver $driver, User $staff, string $country, ?TruckBody $body, array $values): void
    {
        $values = Arr::map($values, fn (mixed $value, string $field): mixed => is_string($value) && self::isDate($field) ? TypedDate::parse($value) ?? $value : $value);

        DB::transaction(function () use ($driver, $staff, $country, $body, $values): void {
            $this->profile->saveCountry($driver, $country);
            $this->confirm($driver, DriverDocument::DriverForm, $values, byDriver: false);
            // Not on the form. A truck shared with another driver never comes out of a form.
            $driver->vehicle?->update(['body' => HomeCountry::body($country, $body)]);
            activity('drivers')->performedOn($driver)->causedBy($staff)->event('form_confirmed')->log('form_confirmed');
        });
    }

    /** Our staff have decided on the file: a form still waiting for its driver is no longer a question. */
    public static function close(Driver $driver): void
    {
        $driver->readings()->where('document', DriverDocument::DriverForm)->where('status', ReadingStatus::Check)
            ->update(['status' => ReadingStatus::Confirmed, 'values' => null, 'confirmed_at' => now()]);
        $driver->unsetRelation('readings');
    }

    private static function isDate(string $field): bool
    {
        return str_ends_with($field, '_date') || str_ends_with($field, '_on');
    }

    /**
     * @param  array<string, mixed>  $changes  what was typed: field => value
     * @param  bool  $byDriver  only the rows the driver changed are named to the reviewer
     *
     * @throws ValidationException
     */
    public function confirm(Driver $driver, DriverDocument $paper, array $changes, bool $byDriver = true): void
    {
        $reading = $driver->readings()->where('document', $paper)->first();
        DriverLocked::unless($reading?->status === ReadingStatus::Check);

        $read = $reading->values ?? [];
        $changes = array_map(fn (mixed $value): string => is_scalar($value) ? trim((string) $value) : '', Arr::only($changes, array_keys($read)));

        DB::transaction(function () use ($driver, $paper, $reading, $read, $changes, $byDriver): void {
            $this->profile->savePaper($driver, $paper, [...$read, ...$changes]);
            // The values now live in the driver's file; here only the names of changed rows stay.
            $reading->update([
                'status' => ReadingStatus::Confirmed,
                'values' => null,
                'corrected' => array_values(array_unique([
                    ...$reading->corrected ?? [],
                    ...$byDriver ? array_keys(array_filter($changes, fn (string $value, string $field): bool => $value !== $read[$field], ARRAY_FILTER_USE_BOTH)) : [],
                ])),
                'confirmed_at' => now(),
            ]);
        });
    }

    /**
     * For the driver app, by paper.
     *
     * @return array<string, array<string, mixed>>
     */
    public function forDriver(Driver $driver): array
    {
        $open = fn (DriverReading $reading): bool => $driver->status->isEditable() || DriverProfile::lacksLicence($driver, $reading->document);

        return $driver->readings->filter($open)->mapWithKeys(fn (DriverReading $reading): array => [$reading->document->value => [
            'id' => $reading->id,
            'status' => $reading->isStuck() ? ReadingStatus::Failed->value : $reading->status->value,
            'wrong_paper' => $reading->reason === DriverReading::NOT_THIS_PAPER,
            'by_hand' => $reading->needsStaff(),
            'fields' => $reading->status === ReadingStatus::Check ? $this->fields($driver, $reading) : [],
        ]])->all();
    }

    /** @return list<array{name: string, value: string, problem: string|null}> the rows waiting for a look */
    public function fields(Driver $driver, DriverReading $reading): array
    {
        $values = $reading->values ?? [];
        $errors = $this->profile->paperErrors($driver, $reading->document, $values);
        // The reader knows only the Iraqi formats. For others our own rules, above, decide about these rows.
        $problems = $driver->country_iso3 === HomeCountry::IRAQ ? $reading->problems ?? []
            : array_filter($reading->problems ?? [], fn (string $problem, string $row): bool => $problem === 'unreadable' || ! in_array($row, HomeCountry::IRAQI_ROWS, true), ARRAY_FILTER_USE_BOTH);
        $doubts = array_map(fn (string $problem): string => __('driver.errors.'.($problem === 'missing' ? 'required' : $problem)), $problems);

        return array_map(fn (string $name, string $value): array => [
            'name' => $name,
            'value' => $value,
            'problem' => $errors[$name] ?? $doubts[$name] ?? null,
        ], array_keys($values), array_values($values));
    }
}
