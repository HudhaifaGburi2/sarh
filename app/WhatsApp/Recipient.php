<?php

namespace App\WhatsApp;

use App\Models\WhatsAppConversation;

/** A phone, or WhatsApp's user id for people who hide theirs. */
final readonly class Recipient
{
    public function __construct(public ?string $phoneE164, public ?string $userId = null) {}

    public static function of(WhatsAppConversation $conversation): self
    {
        return new self($conversation->phone_e164, $conversation->whatsapp_user_id);
    }

    /** @return array<string, string> */
    public function toArray(): array
    {
        return $this->phoneE164 ? ['to' => $this->phoneE164] : ['recipient' => (string) $this->userId];
    }
}
