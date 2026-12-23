<?php

namespace App\Filament\Support;

use App\Support\Phone;
use Closure;
use Filament\Forms\Components\TextInput;

/** A phone typed in any usual way (0770…, +964…), saved in E.164. */
final class PhoneInput
{
    public static function make(string $name): TextInput
    {
        return TextInput::make($name)->tel()
            // Ours below knows Arabic digits; without a pattern here Filament uses its own, which does not.
            ->telRegex('/.*/u')
            ->extraInputAttributes(['dir' => 'ltr'])
            ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                if (filled($value) && Phone::e164((string) $value) === null) {
                    $fail(__('logistics.errors.phone'));
                }
            })
            ->dehydrateStateUsing(fn (?string $state): ?string => Phone::e164($state));
    }
}
