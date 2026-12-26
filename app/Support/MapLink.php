<?php

namespace App\Support;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** The place that a link from Google Maps, or "33.31, 44.36", points at. */
final class MapLink
{
    /** Google's short links hold no place: the address they lead to does. Only this host is ever asked, and nothing after it. */
    private const SHORT = '~(?:https?://)?(maps\.app\.goo\.gl|goo\.gl/maps)/([A-Za-z0-9_-]{4,40})~';

    public static function read(string $text): ?Position
    {
        $text = Digits::latin(trim($text));

        if (preg_match(self::SHORT, $text, $link)) {
            try {
                $text = Http::timeout(5)->connectTimeout(3)->withoutRedirecting()->get("https://{$link[1]}/{$link[2]}")->header('Location');
            } catch (ConnectionException) {
                return null;
            }
        }

        return self::find(rawurldecode($text));
    }

    /** The pin of a place stands in !3d…!4d…; the numbers behind @ are only the middle of the screen. */
    private static function find(string $text): ?Position
    {
        $number = '(-?\d{1,3}\.\d{2,})';

        foreach (["~!3d{$number}!4d{$number}~", "~{$number}\s*,[\s+]*{$number}~"] as $pattern) {
            if (preg_match($pattern, $text, $at) && abs((float) $at[1]) <= 90 && abs((float) $at[2]) <= 180) {
                return new Position((float) $at[1], (float) $at[2]);
            }
        }

        return null;
    }
}
