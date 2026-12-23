<?php

namespace App\WhatsApp;

use App\Enums\MessageStatus;
use App\Jobs\AnswerWhatsApp;
use App\Jobs\ApplyWhatsAppStatus;
use App\Models\WhatsAppConversation;
use App\Models\WhatsAppMessage;
use App\Support\Phone;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Meta's deliveries, saved once each. The same delivery can come twice, late, or out of order. */
final class Inbox
{
    /** Nothing to answer, and never stored. */
    private const IGNORED = ['reaction', 'system', 'unsupported', 'ephemeral', 'request_welcome', 'edit', 'revoke'];

    /** @param array<mixed> $delivery */
    public function receive(array $delivery): void
    {
        $failed = null;

        foreach ((array) data_get($delivery, 'entry.*.changes.*', []) as $change) {
            $value = $change['value'] ?? [];

            // One webhook can serve several numbers of the company; the bot speaks for its own.
            if (($change['field'] ?? null) !== 'messages'
                || (string) data_get($value, 'metadata.phone_number_id') !== (string) config('sarh.whatsapp.phone_number_id')) {
                continue;
            }

            foreach (array_filter((array) ($value['messages'] ?? []), is_array(...)) as $message) {
                try {
                    $this->message($message);
                } catch (Throwable $e) {
                    // The others are saved first. Then Meta hears of the failure and delivers again.
                    $failed = $e;
                }
            }

            foreach ($value['statuses'] ?? [] as $status) {
                ApplyWhatsAppStatus::dispatch(
                    (string) ($status['id'] ?? ''), (string) ($status['status'] ?? ''), (int) ($status['timestamp'] ?? 0),
                    data_get($status, 'pricing.category'), data_get($status, 'errors.0.code'),
                );
            }
        }

        if ($failed) {
            throw $failed;
        }
    }

    /** @param array<string, mixed> $message */
    private function message(array $message): void
    {
        $id = (string) ($message['id'] ?? '');
        $phone = Phone::e164(filled($message['from'] ?? null) ? '+'.ltrim((string) $message['from'], '+') : null);
        $userId = $message['from_user_id'] ?? null;

        if (! $phone && ! $userId && filled($message['from'] ?? null)) {
            Log::warning('A WhatsApp message came from a number we do not recognise, and was not answered.', ['begins' => mb_substr((string) $message['from'], 0, 4)]);
        }

        if ($id === '' || (! $phone && ! $userId) || in_array($message['type'] ?? '', self::IGNORED, true)) {
            return;
        }

        $conversation = WhatsAppConversation::from($phone, $userId);
        $incoming = Incoming::fromMeta($message);

        $saved = WhatsAppMessage::query()->createOrFirst(['provider_message_id' => $id], [
            'conversation_id' => $conversation->id,
            'direction' => WhatsAppMessage::IN,
            'kind' => mb_substr((string) ($message['type'] ?? 'unknown'), 0, 24),
            'body' => mb_substr($incoming->title ?? $incoming->text, 0, 4096),
            'payload' => $message,
            'status' => MessageStatus::Received,
            'sent_at' => Carbon::createFromTimestamp((int) ($message['timestamp'] ?? 0) ?: now()->timestamp),
        ]);

        if ($saved->wasRecentlyCreated) {
            AnswerWhatsApp::dispatch($conversation);
        }
    }
}
