<?php

namespace App\WhatsApp;

use App\Enums\MessageStatus;
use App\Jobs\SendWhatsAppMessage;
use App\Models\WhatsAppConversation;
use App\Models\WhatsAppMessage;

/** Everything the bot says goes through here: saved first, sent by the queue, counted for the cost report. */
final class Messenger
{
    /** An answer to a driver who has just written. */
    public function reply(WhatsAppConversation $conversation, Reply $reply): WhatsAppMessage
    {
        return $this->save($conversation, [
            'kind' => $reply->kind(), 'category' => 'service', 'payload' => $reply->toMeta(), 'body' => $reply->private ? null : $reply->text,
        ]);
    }

    /**
     * News the driver did not ask for just now: the reply while the chat is open, otherwise
     * the approved template. Without a template it is not worth a message
     * to a closed chat. The same $once is never sent twice.
     *
     * @param  list<string>  $values  for the template
     * @param  string  $about  what the template's buttons are about, such as a load's number
     */
    public function tell(WhatsAppConversation $conversation, Reply $reply, ?Template $template, array $values, string $once, string $about = ''): void
    {
        if ((! $template && ! $conversation->isWindowOpen()) || WhatsAppMessage::query()->where('dedupe_key', $once)->exists()) {
            return;
        }

        $locale = app()->getLocale();
        $message = ! $template || $conversation->isWindowOpen()
            ? ['kind' => $reply->kind(), 'category' => 'service', 'payload' => $reply->toMeta(), 'body' => $reply->private ? null : $reply->text]
            : ['kind' => 'template', 'template' => $template->value, 'category' => $template->category(), 'payload' => $template->toMeta($values, $locale, $about), 'body' => $template->preview($values, $locale)];

        $this->save($conversation, [...$message, 'dedupe_key' => $once]);
    }

    /** @param list<string> $values */
    public function template(WhatsAppConversation $conversation, Template $template, array $values = []): void
    {
        $locale = app()->getLocale();
        $this->save($conversation, ['kind' => 'template', 'template' => $template->value, 'category' => $template->category(), 'payload' => $template->toMeta($values, $locale), 'body' => $template->preview($values, $locale)]);
    }

    /** @param array<string, mixed> $message */
    private function save(WhatsAppConversation $conversation, array $message): WhatsAppMessage
    {
        $message = [...$message, 'direction' => WhatsAppMessage::OUT, 'status' => MessageStatus::Queued];
        $once = $message['dedupe_key'] ?? null;
        $saved = $once === null ? $conversation->messages()->create($message)
            : WhatsAppMessage::query()->createOrFirst(['dedupe_key' => $once], [...$message, 'conversation_id' => $conversation->id]);

        if ($saved->wasRecentlyCreated) {
            SendWhatsAppMessage::dispatch($saved);
        }

        return $saved;
    }
}
