<?php

namespace App\Pages;

use App\Models\Media;
use App\Models\Page;
use App\Support\Locales;
use App\Support\LocalizedText;
use Illuminate\Support\Arr;

/**
 * Read access to a block's fields for its view: text in the page's language with the
 * Arabic as a marked fallback, lists, and the page photos the block points to.
 */
final readonly class BlockData
{
    /** @param  array<string, mixed>  $data */
    public function __construct(private array $data, private ?Page $page = null) {}

    public function text(string $key, ?string $locale = null): LocalizedText
    {
        $locale ??= app()->getLocale();
        $value = Arr::get($this->data, $key);

        if (! is_array($value)) {
            return new LocalizedText(trim((string) $value), $locale);
        }

        foreach (array_unique([$locale, Locales::SOURCE]) as $candidate) {
            $text = trim((string) ($value[$candidate] ?? ''));
            if ($text !== '') {
                return new LocalizedText($text, $candidate, $candidate !== $locale);
            }
        }

        return new LocalizedText('', $locale);
    }

    /** The text in the page's language (or Arabic), or null when there is none. */
    public function string(string $key): ?string
    {
        $text = $this->text($key)->text;

        return $text === '' ? null : $text;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return Arr::get($this->data, $key, $default);
    }

    /** @return list<self> */
    public function items(string $key): array
    {
        return collect((array) Arr::get($this->data, $key, []))
            ->filter(fn (mixed $item): bool => is_array($item))
            ->map(fn (array $item): self => new self($item, $this->page))
            ->values()->all();
    }

    /** A page photo chosen in the block, if it still exists. */
    public function media(string $key): ?Media
    {
        $id = Arr::get($this->data, $key);
        $media = $id && $this->page ? $this->page->getMedia('gallery')->firstWhere('id', (int) $id) : null;

        return $media instanceof Media ? $media : null;
    }

    /** @return list<Media> page photos chosen in the block, in the chosen order */
    public function mediaList(string $key): array
    {
        $photos = $this->page?->getMedia('gallery')->keyBy('id');

        return collect((array) Arr::get($this->data, $key, []))
            ->map(fn (mixed $id): mixed => $photos?->get((int) $id))
            ->filter(fn (mixed $media): bool => $media instanceof Media)
            ->values()->all();
    }
}
