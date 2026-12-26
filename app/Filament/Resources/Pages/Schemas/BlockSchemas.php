<?php

namespace App\Filament\Resources\Pages\Schemas;

use App\Enums\BlockType;
use App\Models\Media;
use App\Models\Page;
use App\Pages\PageLinks;
use App\Support\Locales;
use Filament\Forms\Components\Builder\Block;
use Filament\Forms\Components\MarkdownEditor;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Text;
use Livewire\Component as Livewire;

/**
 * The admin fields of each block (App\Enums\BlockType). Text fields come in pairs, Arabic
 * then English, side by side; the English may stay empty (the page then shows the Arabic).
 */
final class BlockSchemas
{
    /** @return list<Block> */
    public static function blocks(): array
    {
        return array_map(fn (BlockType $type): Block => Block::make($type->value)
            ->label(fn (?array $state): string => self::label($type, $state))
            ->icon($type->getIcon())
            ->schema([
                Text::make($type->description())->color('gray'),
                ...self::fields($type),
                Toggle::make('is_visible')->label(__('pages.fields.is_visible'))->default(true),
            ]), BlockType::cases());
    }

    /**
     * "Statement · From the rivers of Mesopotamia…": the type and the block's own title.
     *
     * @param  array<string, mixed>|null  $state
     */
    private static function label(BlockType $type, ?array $state): string
    {
        $locale = app()->getLocale();
        $title = collect(['title', 'text', 'eyebrow'])
            ->map(fn (string $key): ?string => $state[$key][$locale] ?? $state[$key][Locales::SOURCE] ?? null)
            ->first(fn (?string $text): bool => filled($text));
        $hidden = ($state['is_visible'] ?? true) ? '' : ' ('.__('pages.fields.hidden').')';

        return $type->getLabel().($title ? ' · '.str($title)->limit(60) : '').$hidden;
    }

    /** @return list<Component|Toggle|Select|Repeater|MarkdownEditor> */
    private static function fields(BlockType $type): array
    {
        return match ($type) {
            BlockType::Hero => [
                self::text('eyebrow'), self::text('title', required: true), self::text('lead', rows: 3),
                self::photo('image')->helperText(__('pages.hints.hero_image')),
            ],
            BlockType::Statement => [self::text('text', required: true, rows: 2), self::text('lead', rows: 3)],
            BlockType::Showcase, BlockType::MarketsMap, BlockType::Gallery, BlockType::SitePhotos, BlockType::Contact => [
                self::text('title'), self::text('lead', rows: 2),
                ...($type === BlockType::Gallery ? [self::photo('images', multiple: true)] : []),
                ...($type === BlockType::SitePhotos ? [Select::make('show')->label(__('pages.fields.show'))
                    ->options(['sites' => __('pages.fields.show_sites'), 'lab' => __('pages.fields.show_lab')])->default('sites')->selectablePlaceholder(false)] : []),
            ],
            BlockType::FeaturedGrades, BlockType::StatRow, BlockType::LogoStrip => [self::text('title')],
            BlockType::FeatureList => [
                self::text('eyebrow'), self::text('title'),
                Repeater::make('items')->label(__('pages.fields.items'))
                    ->schema([self::text('title', required: true), self::text('text', rows: 3)])
                    ->itemLabel(fn (array $state): ?string => $state['title'][app()->getLocale()] ?? $state['title'][Locales::SOURCE] ?? null)
                    ->collapsible()->reorderableWithButtons()->minItems(1)->maxItems(8)->defaultItems(2),
            ],
            BlockType::Split => [
                self::text('eyebrow'), self::text('title'), self::text('text', rows: 5),
                Grid::make(['default' => 1, 'md' => 2])->schema([
                    self::photo('image'),
                    Select::make('side')->label(__('pages.fields.side'))
                        ->options(['start' => __('pages.fields.side_start'), 'end' => __('pages.fields.side_end')])->default('start')->selectablePlaceholder(false),
                    Select::make('link')->label(__('pages.fields.link'))->options(PageLinks::options())->placeholder(__('pages.fields.no_link')),
                ]),
                self::text('link_label'),
            ],
            BlockType::Faq => [
                self::text('title'),
                Repeater::make('items')->label(__('pages.fields.questions'))
                    ->schema([self::text('question', required: true), self::text('answer', required: true, rows: 3)])
                    ->itemLabel(fn (array $state): ?string => $state['question'][app()->getLocale()] ?? $state['question'][Locales::SOURCE] ?? null)
                    ->collapsible()->reorderableWithButtons()->minItems(1)->defaultItems(1),
            ],
            BlockType::RichText => [self::text('title'), self::markdown('body')],
            BlockType::CtaBand => [self::text('title', required: true), self::text('text', rows: 2)],
        };
    }

    /** One text in both languages, side by side: Arabic (required if $required), then English. */
    public static function text(string $key, bool $required = false, int $rows = 0, ?string $hint = null): Grid
    {
        $fields = collect(Locales::all())->map(function (array $locale, string $code) use ($key, $required, $rows, $hint) {
            $field = $rows > 0 ? Textarea::make("{$key}.{$code}")->rows($rows) : TextInput::make("{$key}.{$code}")->maxLength(255);

            return $field->label(__("pages.fields.{$key}").' ('.$locale['native'].')')
                ->required($required && $code === Locales::SOURCE)
                ->helperText($hint)
                ->extraInputAttributes(['dir' => $locale['dir']]);
        })->values()->all();

        return Grid::make(['default' => 1, 'md' => 2])->schema($fields);
    }

    /** Markdown in both languages, one above the other (long text needs the width). */
    private static function markdown(string $key): Grid
    {
        return Grid::make(1)->schema(collect(Locales::all())->map(fn (array $locale, string $code) => MarkdownEditor::make("{$key}.{$code}")
            ->label(__("pages.fields.{$key}").' ('.$locale['native'].')')
            ->required($code === Locales::SOURCE)
            ->toolbarButtons([['bold', 'italic', 'link'], ['heading', 'bulletList', 'orderedList'], ['undo', 'redo']])
            ->extraAttributes(['dir' => $locale['dir']]))->values()->all());
    }

    /** A choice among the page's photos (Photos tab), shown as thumbnails. */
    private static function photo(string $key, bool $multiple = false): Select
    {
        return Select::make($key)
            ->label(__($multiple ? 'pages.fields.images' : 'pages.fields.image'))
            ->multiple($multiple)
            ->allowHtml()
            ->searchable(false)
            ->options(function (Livewire $livewire): array {
                $page = method_exists($livewire, 'getRecord') ? $livewire->getRecord() : null;

                return $page instanceof Page ? $page->getMedia('gallery')->whereInstanceOf(Media::class)->mapWithKeys(fn (Media $media): array => [
                    $media->id => '<span style="display:flex;align-items:center;gap:.75rem"><img src="'.e(url($media->thumbnailUrl())).'" alt="" style="width:3.5rem;height:2.5rem;object-fit:cover;border-radius:4px">'.e($media->caption() ?? $media->name).'</span>',
                ])->all() : [];
            })
            ->helperText(__('pages.hints.photos'));
    }
}
