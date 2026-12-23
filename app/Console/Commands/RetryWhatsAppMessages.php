<?php

namespace App\Console\Commands;

use App\Enums\MessageStatus;
use App\Jobs\AnswerWhatsApp;
use App\Jobs\SendWhatsAppMessage;
use App\Models\WhatsAppConversation;
use App\Models\WhatsAppMessage;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Every message is in the database before a worker sees it. When a worker dies or Redis loses
 * its queue, this puts what was left behind back in line. Runs every minute.
 */
#[Signature('whatsapp:retry')]
#[Description('Queues WhatsApp messages that were saved but not sent or answered')]
class RetryWhatsAppMessages extends Command
{
    /** Longer than all tries of SendWhatsAppMessage take. */
    private const MINUTES = 12;

    public function handle(): int
    {
        $old = now()->subMinutes(self::MINUTES);
        $mine = fn (string $direction) => WhatsAppMessage::query()->where('direction', $direction)->where('created_at', '>', now()->subDay());

        // An answer that comes a day late confuses more than none.
        $mine(WhatsAppMessage::OUT)->where('status', MessageStatus::Sending)->where('updated_at', '<', $old)
            ->where('attempts', '<', SendWhatsAppMessage::MAX_ATTEMPTS)->update(['status' => MessageStatus::Queued, 'updated_at' => $old]);

        $mine(WhatsAppMessage::OUT)->where('status', MessageStatus::Queued)->where('updated_at', '<=', $old)
            ->orderBy('id')->limit(200)->get()->each(function (WhatsAppMessage $message): void {
                $message->touch();
                SendWhatsAppMessage::dispatch($message);
            });

        $waiting = $mine(WhatsAppMessage::IN)->where('status', MessageStatus::Received)->where('created_at', '<', now()->subMinutes(3))->distinct()->pluck('conversation_id');
        WhatsAppConversation::query()->findMany($waiting)->each(fn (WhatsAppConversation $conversation) => AnswerWhatsApp::dispatch($conversation));

        return self::SUCCESS;
    }
}
