<?php

namespace App\WhatsApp;

use App\Settings\BotSettings;
use Illuminate\Support\Facades\Storage;

/**
 * The short "how to order" videos of the bot, one for each language of the buyers (ADR 0033). Staff upload and replace them in
 * Settings › WhatsApp bot. What WhatsApp plays: MP4 with H.264 and AAC, at most 16 MB.
 * https://developers.facebook.com/documentation/business-messaging/whatsapp/business-phone-numbers/media
 */
final class GuideVideos
{
    public const DISK = 'media';

    public const FOLDER = 'bot-guides';

    /** Just under Meta's 16 MB, which may be counted in millions. */
    public const MAX_KB = 15_600;

    /** @return array{url: string, language: string}|null the video for someone who reads this language, or the English one */
    public static function for(string $language): ?array
    {
        // English helps a buyer who chose Hindi or Chinese. In Arabic and Kurdish the written steps are better than a foreign film.
        foreach (in_array($language, ['ar', 'ckb'], true) ? [$language] : array_unique([$language, 'en']) as $try) {
            $path = self::paths()[$try] ?? null;

            // WhatsApp refuses the whole message when it cannot fetch the video.
            if ($path !== null && Storage::disk(self::DISK)->exists($path)) {
                return ['url' => Storage::disk(self::DISK)->url($path), 'language' => $try];
            }
        }

        return null;
    }

    /** @return array<string, string> language => path on the disk */
    public static function paths(): array
    {
        return array_filter(app(BotSettings::class)->guide_videos, filled(...));
    }

    /** @param array<string, string> $before the paths of before, whose replaced files nobody needs any more */
    public static function forget(array $before): void
    {
        Storage::disk(self::DISK)->delete(array_values(array_diff($before, self::paths())));
    }

    /** A phone can film in H.265, which WhatsApp does not play: the name of the codec stands in the file. */
    public static function isPlayable(string $contents): bool
    {
        return str_contains($contents, 'avc1') || str_contains($contents, 'avc3');
    }
}
