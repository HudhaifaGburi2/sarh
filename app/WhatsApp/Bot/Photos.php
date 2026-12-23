<?php

namespace App\WhatsApp\Bot;

use App\WhatsApp\Gateway;
use App\WhatsApp\GatewayError;
use App\WhatsApp\Reply;
use Closure;
use Illuminate\Validation\ValidationException;

/** Brings a photo from WhatsApp to the action that keeps it, and removes our copy. */
final class Photos
{
    public function __construct(private readonly Gateway $gateway) {}

    /**
     * @param  Closure(string): mixed  $save  gets the path of the photo
     * @return Reply|null what to say when the photo could not be used
     */
    public function bring(string $mediaId, Closure $save): ?Reply
    {
        $path = null;

        try {
            $path = $this->gateway->download($mediaId);
            $save($path);
        } catch (GatewayError $e) {
            // Not the photo's fault, so the driver is not asked for another one.
            if ($e->retry || $e->isOurs) {
                throw $e;
            }

            report($e);

            return Reply::text(__('bot.photo_again'));
        } catch (ValidationException) {
            return Reply::text(__('bot.photo_again'));
        } finally {
            if ($path !== null) {
                @unlink($path);
            }
        }

        return null;
    }

    /** "Typing…" while a photo is on its way to be read. A courtesy only. */
    public function busy(string $messageId): void
    {
        try {
            $this->gateway->typing($messageId);
        } catch (GatewayError) {
        }
    }
}
