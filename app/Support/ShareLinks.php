<?php

namespace App\Support;

use App\Models\Media;

/**
 * Short public links to catalogue photos (/m/{hash}), for WhatsApp messages: a link cannot
 * attach a file, but WhatsApp shows a preview card for it. The hash is the media id in
 * base 62 plus a 4-character signature, so ids cannot be guessed or walked through.
 */
final class ShareLinks
{
    private const ALPHABET = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';

    private const SIGNATURE_LENGTH = 4;

    public static function forMedia(Media $media, ?string $locale = null): string
    {
        $url = route('media.share', ['hash' => self::encode((int) $media->getKey())]);

        return $locale && $locale !== Locales::SOURCE ? $url.'?lang='.$locale : $url;
    }

    public static function encode(int $id): string
    {
        $body = self::base62($id);

        return $body.self::signature($body);
    }

    /** The media id, or null when the hash was not made here. */
    public static function decode(string $hash): ?int
    {
        if (strlen($hash) <= self::SIGNATURE_LENGTH || ! preg_match('/^[0-9a-zA-Z]+$/', $hash)) {
            return null;
        }

        $body = substr($hash, 0, -self::SIGNATURE_LENGTH);

        if (! hash_equals(self::signature($body), substr($hash, -self::SIGNATURE_LENGTH))) {
            return null;
        }

        $id = 0;
        foreach (str_split($body) as $char) {
            $id = $id * 62 + strpos(self::ALPHABET, $char);
        }

        return $id;
    }

    private static function base62(int $id): string
    {
        $out = '';
        do {
            $out = self::ALPHABET[$id % 62].$out;
            $id = intdiv($id, 62);
        } while ($id > 0);

        return $out;
    }

    private static function signature(string $body): string
    {
        $mac = hash_hmac('sha256', 'media-share:'.$body, (string) config('app.key'), true);
        $value = unpack('N', substr($mac, 0, 4))[1];

        return substr(str_pad(self::base62($value), self::SIGNATURE_LENGTH, '0', STR_PAD_LEFT), -self::SIGNATURE_LENGTH);
    }
}
