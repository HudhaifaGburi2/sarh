<?php

namespace App\Filament\Support;

use App\Models\Contracts\ReportsTranslationStatus;
use Filament\Tables\Columns\TextColumn;

/** "AR ✓ EN ✗": whether each locale has every required text. */
final class TranslationStatusColumn
{
    public static function make(): TextColumn
    {
        return TextColumn::make('translation_status')
            ->label(__('admin.fields.translations'))
            ->state(function (ReportsTranslationStatus $record): array {
                return collect($record->translationStatus())
                    ->map(fn (bool $complete, string $locale): string => strtoupper($locale).' '.($complete ? '✓' : '✗'))
                    ->values()
                    ->all();
            })
            ->badge()
            ->color(fn (string $state): string => str_ends_with($state, '✓') ? 'success' : 'danger')
            ->tooltip(fn (ReportsTranslationStatus $record): string => collect($record->translationStatus())
                ->map(fn (bool $complete, string $locale): string => strtoupper($locale).': '.__($complete ? 'admin.translation.complete' : 'admin.translation.missing'))
                ->implode(' · '));
    }
}
