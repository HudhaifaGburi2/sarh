<?php

namespace App\Filament\Support;

use App\Support\Weight;
use Closure;
use Filament\Forms\Components\TextInput;

/** A weight typed in tons (Arabic digits too) and saved in whole kilograms. */
final class TonsInput
{
    public static function make(string $name, int $maxTons = 1000000): TextInput
    {
        return TextInput::make($name)->suffix(__('loads.fields.tons_short'))
            ->extraInputAttributes(['dir' => 'ltr', 'inputmode' => 'decimal'])
            ->formatStateUsing(fn (?int $state): ?string => $state === null ? null : str_replace(',', '', Weight::tons($state)))
            ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail) use ($maxTons): void {
                $kg = Weight::kg($value);
                if (filled($value) && ($kg === null || $kg < 1 || $kg > $maxTons * 1000)) {
                    $fail(__('loads.errors.tons'));
                }
            })
            ->dehydrateStateUsing(fn (string|int|float|null $state): ?int => filled($state) ? Weight::kg($state) : null);
    }
}
