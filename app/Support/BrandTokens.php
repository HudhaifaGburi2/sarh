<?php

namespace App\Support;

use RuntimeException;

/**
 * Reads colour values from resources/css/tokens.css, the single source of truth
 * for the brand palette. PHP code that needs a colour (the Filament theme, PDF
 * templates, OG image renderers) asks this class instead of repeating a hex value.
 */
final class BrandTokens
{
    /** @var array<string, string>|null */
    private static ?array $cache = null;

    /**
     * Raw value of a custom property declared in :root, e.g. the hex value of "navy-900".
     */
    public static function get(string $name): string
    {
        $tokens = self::all();
        $name = ltrim($name, '-');

        if (! array_key_exists($name, $tokens)) {
            throw new RuntimeException("Unknown brand token [--{$name}].");
        }

        return $tokens[$name];
    }

    /**
     * Every custom property declared in the first :root block of tokens.css.
     *
     * @return array<string, string>
     */
    public static function all(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }

        $css = (string) file_get_contents(resource_path('css/tokens.css'));
        $css = (string) preg_replace('#/\*.*?\*/#s', '', $css);

        if (! preg_match('/:root\s*\{(.*?)\}/s', $css, $root)) {
            throw new RuntimeException('tokens.css has no :root block.');
        }

        preg_match_all('/--([a-z0-9-]+)\s*:\s*([^;]+);/i', $root[1], $matches, PREG_SET_ORDER);

        $tokens = [];
        foreach ($matches as [, $name, $value]) {
            $tokens[$name] = trim($value);
        }

        return self::$cache = $tokens;
    }

    /**
     * Resolve var() chains so semantic tokens return a concrete colour.
     */
    public static function resolve(string $name, int $depth = 0): string
    {
        $value = self::get($name);

        if ($depth < 8 && preg_match('/^var\(--([a-z0-9-]+)\)$/i', $value, $ref)) {
            return self::resolve($ref[1], $depth + 1);
        }

        return $value;
    }

    public static function flush(): void
    {
        self::$cache = null;
    }
}
