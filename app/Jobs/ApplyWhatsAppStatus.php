<?php

namespace App\Jobs;

use App\Enums\MessageStatus;
use App\Models\WhatsAppMessage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Meta's report on a message of ours: sent, delivered, read or failed, and what it is billed as. */
class ApplyWhatsAppStatus implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public int $backoff = 5;

    public function __construct(public string $messageId, public string $status, public int $timestamp, public ?string $category = null, public string|int|null $error = null)
    {
        $this->onQueue(AnswerWhatsApp::QUEUE);
    }

    public function handle(): void
    {
        $status = MessageStatus::tryFrom($this->status);

        if (! in_array($status, [MessageStatus::Sent, MessageStatus::Delivered, MessageStatus::Read, MessageStatus::Failed], true)) {
            return;
        }

        $found = DB::transaction(function () use ($status): bool {
            $message = WhatsAppMessage::query()->where('provider_message_id', $this->messageId)->where('direction', WhatsAppMessage::OUT)->lockForUpdate()->first();

            if (! $message) {
                return false;
            }

            $at = $this->timestamp > 0 ? Carbon::createFromTimestamp($this->timestamp) : now();
            $message->fill([
                'category' => in_array($this->category, ['service', 'utility', 'marketing', 'authentication'], true) ? $this->category : $message->category,
                // "read" can arrive without "delivered".
                'delivered_at' => $message->delivered_at ?? (in_array($status, [MessageStatus::Delivered, MessageStatus::Read], true) ? $at : null),
                'read_at' => $message->read_at ?? ($status === MessageStatus::Read ? $at : null),
            ]);

            if ($status->rank() > $message->status->rank()) {
                $message->fill(['status' => $status, 'error' => $status === MessageStatus::Failed ? 'Meta: '.$this->error : null]);
            }

            return $message->save();
        });

        // The report can overtake our own note of the message's id. Sign-in codes are not in the log.
        if (! $found && $this->attempts() < $this->tries) {
            $this->release($this->backoff);
        }
    }
}
