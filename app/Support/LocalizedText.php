<?php

namespace App\Support;

use Illuminate\Contracts\Support\Htmlable;
use Stringable;

/**
 * A translatable field's text for the page's locale. When the record has no text in
 * that locale, the Arabic source text is used instead and the element that shows it
 * must say so: attributes() gives lang and dir for that element.
 */
final class LocalizedText implements Htmlable, Stringable
{
    public function __construct(
        public readonly string $text,
        public readonly string $locale,
        public readonly bool $isFallback = false,
    ) {}

    /** @return array<string, string> lang and dir, only when the text is not in the page's language */
    public function attributes(): array
    {
        return $this->isFallback ? ['lang' => $this->locale, 'dir' => Locales::dir($this->locale)] : [];
    }

    /**
     * The same text with a number and its following unit kept on one line: a symbol
     * (25 °C, 99 %) or a short word of up to four letters (180 kg, 180 كغم, 1 MT).
     */
    public function keepUnits(): self
    {
        $text = preg_replace('/(\d) (?=[°%٪]|\p{L}{1,4}(?:\P{L}|$))/u', "$1\u{00A0}", $this->text);

        return new self((string) $text, $this->locale, $this->isFallback);
    }

    public function isEmpty(): bool
    {
        return trim($this->text) === '';
    }

    public function toHtml(): string
    {
        return e($this->text);
    }

    public function __toString(): string
    {
        return $this->text;
    }
}
