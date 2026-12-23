<?php

namespace App\WhatsApp;

use App\Support\Phone;

/** What a person sent, whatever shape Meta gives it. */
final readonly class Incoming
{
    /**
     * @param  string  $type  text, button, photo, voice, location, phone or other
     * @param  string|null  $button  our id of the button or row that was tapped
     * @param  string|null  $title  what stood on it
     * @param  array{0: float, 1: float}|null  $location  latitude, longitude
     * @param  string|null  $phone  the sender's own number, shared with WhatsApp's button
     */
    public function __construct(
        public string $type,
        public string $text = '',
        public ?string $button = null,
        public ?string $title = null,
        public ?string $mediaId = null,
        public ?array $location = null,
        public ?string $phone = null,
        public string $id = '',
    ) {}

    /** The text in small letters, without the signs around it. With mb_trim: trim() cuts Arabic letters in two. */
    public function plain(): string
    {
        return mb_strtolower(mb_trim($this->text, " .!؟?\n"));
    }

    /** @param array<string, mixed> $message */
    public static function fromMeta(array $message): self
    {
        $id = (string) ($message['id'] ?? '');
        $type = (string) ($message['type'] ?? '');
        $media = $message[$type] ?? [];

        // A photo sent "as a document" keeps its full quality; other documents are not photos.
        if ($type === 'image' || ($type === 'document' && str_starts_with((string) ($media['mime_type'] ?? ''), 'image/'))) {
            return new self('photo', mediaId: (string) ($media['id'] ?? ''), id: $id);
        }

        $reply = $message['interactive']['button_reply'] ?? $message['interactive']['list_reply'] ?? null;

        return match (true) {
            $type === 'text' => new self('text', trim((string) data_get($message, 'text.body')), id: $id),
            $reply !== null => new self('button', button: (string) $reply['id'], title: (string) ($reply['title'] ?? ''), id: $id),
            $type === 'button' => new self('button', button: (string) data_get($message, 'button.payload'), title: (string) data_get($message, 'button.text'), id: $id),
            in_array($type, ['audio', 'voice', 'video'], true) => new self('voice', id: $id),
            $type === 'location' => new self('location', location: [(float) data_get($message, 'location.latitude'), (float) data_get($message, 'location.longitude')], id: $id),
            // Only the answer to our own button: any other contact card can be someone else's.
            $type === 'contacts' && data_get($message, 'contacts.0.origin', $message['origin'] ?? null) === 'contact_request' => new self('phone', phone: Phone::e164('+'.preg_replace('/\D/', '', (string) (data_get($message, 'contacts.0.phones.0.wa_id') ?: data_get($message, 'contacts.0.phones.0.phone')))), id: $id),
            default => new self('other', id: $id),
        };
    }
}
