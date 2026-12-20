<?php

namespace App\Filament\Support;

use App\Models\Contracts\HasShareImage;
use App\Support\Locales;
use Closure;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Livewire\Component;

/**
 * Page title and description for search engines, with a live preview of the search
 * result and of the WhatsApp link card. Empty fields fall back to the record's name
 * and summary, the same way the public pages will. The preview follows the content
 * language being edited (the page's language switcher), not the admin interface language.
 */
final class SeoFields
{
    /**
     * @param  string  $titleFallback  form field used when the title is empty
     * @param  string  $descriptionFallback  form field used when the description is empty
     * @param  Closure(?Model, string): string  $url  public address of the record in a locale
     * @return list<TextInput|Textarea|View>
     */
    public static function make(string $titleFallback, string $descriptionFallback, Closure $url): array
    {
        return [
            TextInput::make('seo_title')->label(__('admin.fields.seo_title'))
                ->maxLength(70)->helperText(__('admin.hints.seo_title'))->live(onBlur: true),
            Textarea::make('seo_description')->label(__('admin.fields.seo_description'))
                ->maxLength(200)->rows(3)->helperText(__('admin.hints.seo_description'))->live(onBlur: true),
            View::make('filament.forms.seo-preview')
                ->viewData(function (Get $get, ?Model $record, Component $livewire) use ($titleFallback, $descriptionFallback, $url): array {
                    $locale = property_exists($livewire, 'activeLocale') && is_string($livewire->activeLocale)
                        ? $livewire->activeLocale
                        : app()->getLocale();

                    return [
                        'locale' => $locale,
                        'dir' => Locales::all()[$locale]['dir'] ?? 'ltr',
                        'title' => Str::limit(strip_tags((string) ($get('seo_title') ?: $get($titleFallback))), 60).' | '.__('admin.seo.site_name', locale: $locale),
                        'description' => Str::limit(strip_tags((string) ($get('seo_description') ?: $get($descriptionFallback))), 160),
                        'url' => $url($record, $locale),
                        'image' => $record instanceof HasShareImage ? $record->shareImage()?->getAvailableUrl(['og']) : null,
                    ];
                }),
        ];
    }
}
