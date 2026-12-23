<?php

namespace App\Drivers\Reading;

use App\Drivers\DriverLocked;
use App\Drivers\DriverProfile;
use App\Enums\DriverDocument;
use App\Enums\Governorate;
use App\Enums\ReadingStatus;
use App\Events\DriverPaperRead;
use App\Jobs\ReadDriverPaper;
use App\Models\Driver;
use App\Models\DriverReading;
use App\Support\TypedDate;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Registration from photos (ADR 0010): the driver photographs the paper form and the licence,
 * the reader returns every field, and the driver is asked only about what is missing or wrong.
 * Nothing read reaches the driver's file before it passes the rules of the typed form.
 */
final class DriverPapers
{
    /** Which consent text the driver agreed to (lang: driver.paper.consent, bot.welcome). Change it with the text. */
    public const CONSENT_VERSION = '2026-12-23';

    public function __construct(private readonly PaperReader $reader, private readonly DriverProfile $profile) {}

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

        if (! $this->reader->isReady() || $this->limitReached($driver)) {
            $this->notRead($reading, $this->reader->isReady() ? 'limit reached' : 'not set up');

            return;
        }

        RateLimiter::hit(self::driverKey($driver), 86400);
        RateLimiter::hit('reading:total', 86400);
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
            $this->notRead($reading, 'not_this_paper');

            return;
        }

        $reading->update(['status' => ReadingStatus::Check, 'values' => $values, 'problems' => $answer->problems]);
        $driver = $reading->driver;

        if ($reading->document === DriverDocument::DrivingLicence
            && ($driver->status->isEditable() || DriverProfile::lacksLicence($driver, $reading->document))
            && $answer->problems === [] && $this->profile->paperErrors($driver, $reading->document, $values) === []) {
            $this->confirm($driver, $reading->document, []);
        }

        DriverPaperRead::dispatch($reading);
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
            str_ends_with($field, '_date') || str_ends_with($field, '_on') => TypedDate::parse($value) ?? $value,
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
     * @param  array<string, mixed>  $changes  what the driver typed: field => value
     *
     * @throws ValidationException
     */
    public function confirm(Driver $driver, DriverDocument $paper, array $changes): void
    {
        $reading = $driver->readings()->where('document', $paper)->first();
        DriverLocked::unless($reading?->status === ReadingStatus::Check);

        $read = $reading->values ?? [];
        $changes = array_map(fn (mixed $value): string => is_scalar($value) ? trim((string) $value) : '', Arr::only($changes, array_keys($read)));

        DB::transaction(function () use ($driver, $paper, $reading, $read, $changes): void {
            $this->profile->savePaper($driver, $paper, [...$read, ...$changes]);
            // The values now live in the driver's file; here only the names of changed rows stay.
            $reading->update([
                'status' => ReadingStatus::Confirmed,
                'values' => null,
                'corrected' => array_values(array_unique([
                    ...$reading->corrected ?? [],
                    ...array_keys(array_filter($changes, fn (string $value, string $field): bool => $value !== $read[$field], ARRAY_FILTER_USE_BOTH)),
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
            'wrong_paper' => $reading->reason === 'not_this_paper',
            'fields' => $reading->status === ReadingStatus::Check ? $this->fields($driver, $reading) : [],
        ]])->all();
    }

    /** @return list<array{name: string, value: string, problem: string|null}> */
    private function fields(Driver $driver, DriverReading $reading): array
    {
        $values = $reading->values ?? [];
        $errors = $this->profile->paperErrors($driver, $reading->document, $values);
        $doubts = array_map(fn (string $problem): string => __('driver.errors.'.($problem === 'missing' ? 'required' : $problem)), $reading->problems ?? []);

        return array_map(fn (string $name, string $value): array => [
            'name' => $name,
            'value' => $value,
            'problem' => $errors[$name] ?? $doubts[$name] ?? null,
        ], array_keys($values), array_values($values));
    }

    private function limitReached(Driver $driver): bool
    {
        return RateLimiter::tooManyAttempts(self::driverKey($driver), (int) config('sarh.reading.per_day_driver'))
            || RateLimiter::tooManyAttempts('reading:total', (int) config('sarh.reading.per_day_total'));
    }

    private static function driverKey(Driver $driver): string
    {
        return 'reading:driver:'.$driver->id;
    }
}
