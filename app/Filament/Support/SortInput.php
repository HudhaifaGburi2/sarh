<?php

namespace App\Filament\Support;

use Filament\Forms\Components\TextInput;

/** The place in a list, smallest first. Left empty it is 0. */
final class SortInput
{
    public static function make(): TextInput
    {
        return TextInput::make('sort')->label(__('admin.fields.sort'))->integer()->minValue(0)->maxValue(65535)->default(0)
            ->dehydrateStateUsing(fn (mixed $state): int => (int) $state);
    }
}
