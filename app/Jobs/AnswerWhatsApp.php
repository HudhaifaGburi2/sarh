<?php

namespace App\Jobs;

use App\Enums\MessageStatus;
use App\Models\WhatsAppConversation;
use App\Models\WhatsAppMessage;
use App\WhatsApp\Bot\Bot;
use App\WhatsApp\Incoming;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;
use Illuminate\Queue\Attributes\WithoutRelations;
use Illuminate\Support\Facades\Cache;
use Throwable;

/** Answers what waits in one chat: one worker at a time, in the order the driver sent it. */
#[DeleteWhenMissingModels]
class AnswerWhatsApp implements ShouldQueue
{
    use Queueable;

    public const QUEUE = 'whatsapp';

    /** Waiting for another worker counts as a try. Two seconds each: longer than the lock a killed worker leaves. */
    public int $tries = 60;

    public int $maxExceptions = 3;

    public int $timeout = 85;

    public function __construct(#[WithoutRelations] public WhatsAppConversation $conversation)
    {
        $this->onQueue(self::QUEUE);
        $this->afterCommit();
    }

    public function handle(Bot $bot): void
    {
        $lock = Cache::lock('whatsapp-chat:'.$this->conversation->id, 90);

        if (! $lock->get()) {
            $this->release(2);

            return;
        }

        try {
            while ($message = $this->next()) {
                $this->answer($bot, $message);
            }
        } finally {
            $lock->release();
        }
    }

    private function next(): ?WhatsAppMessage
    {
        return $this->conversation->messages()->where('direction', WhatsAppMessage::IN)->where('status', MessageStatus::Received)
            ->orderBy('sent_at')->orderBy('id')->first();
    }

    private function answer(Bot $bot, WhatsAppMessage $message): void
    {
        $message->increment('attempts');

        try {
            $bot->answer($this->conversation->refresh(), Incoming::fromMeta($message->payload ?? []), $message);
        } catch (Throwable $e) {
            if ($message->attempts < 3 && $this->job !== null && config('queue.default') !== 'sync') {
                throw $e;
            }

            // Never leave the driver in silence, and never let one message block the chat.
            report($e);
            $message->update(['status' => MessageStatus::Failed, 'payload' => null, 'error' => class_basename($e)]);
            $bot->sorry($this->conversation);

            return;
        }

        $message->update(['status' => MessageStatus::Handled, 'payload' => null]);
    }
}
