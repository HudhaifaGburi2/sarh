<?php

namespace App\WhatsApp\Cloud;

use App\WhatsApp\Gateway;
use App\WhatsApp\GatewayError;
use App\WhatsApp\Recipient;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * WhatsApp without WhatsApp: nothing leaves the server, and Admin › WhatsApp simulator shows
 * the chat. For development and staging until there is a number; never in production.
 */
final class Simulator implements Gateway
{
    public const FOLDER = 'whatsapp-simulator';

    public static function isOn(): bool
    {
        return config('sarh.whatsapp.gateway') === 'simulator' && ! app()->isProduction();
    }

    public function isReady(): bool
    {
        return self::isOn();
    }

    public function send(Recipient $to, array $message): string
    {
        return self::isOn() ? 'sim.'.Str::ulid() : throw new GatewayError('The simulator is off.');
    }

    public function typing(string $messageId): void {}

    public function download(string $mediaId): string
    {
        $file = self::FOLDER.'/'.basename($mediaId);

        if (! Storage::disk('local')->exists($file)) {
            throw new GatewayError('No such photo.');
        }

        $path = (string) tempnam(sys_get_temp_dir(), 'wa-photo');
        file_put_contents($path, Storage::disk('local')->get($file));
        Storage::disk('local')->delete($file);

        return $path;
    }
}
