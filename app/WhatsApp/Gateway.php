<?php

namespace App\WhatsApp;

/** The one door to WhatsApp's servers: Meta's Cloud API, or the simulator outside production. */
interface Gateway
{
    public function isReady(): bool;

    /**
     * @param  array<string, mixed>  $message  Meta's message object, without the recipient
     * @return string WhatsApp's id of the message
     *
     * @throws GatewayError
     */
    public function send(Recipient $to, array $message): string;

    /** Marks a message as read and shows "typing…" until we answer, at most 25 seconds. */
    public function typing(string $messageId): void;

    /**
     * Saves a photo the driver sent to a temporary file, which the caller deletes.
     *
     * @throws GatewayError
     */
    public function download(string $mediaId): string;
}
