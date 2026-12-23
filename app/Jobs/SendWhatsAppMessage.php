<?php

namespace App\Jobs;

use App\Enums\MessageStatus;
use App\Models\WhatsAppMessage;
use App\WhatsApp\Cloud\Simulator;
use App\WhatsApp\Gateway;
use App\WhatsApp\GatewayError;
use App\WhatsApp\Recipient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;
use Illuminate\Queue\Attributes\WithoutRelations;

/** Sends one saved message. Only one worker can take it, so it is never sent twice by accident. */
#[DeleteWhenMissingModels]
class SendWhatsAppMessage implements ShouldQueue
{
    use Queueable;

    public const MAX_ATTEMPTS = 5;

    public int $tries = self::MAX_ATTEMPTS;

    public int $timeout = 40;

    public function __construct(#[WithoutRelations] public WhatsAppMessage $message)
    {
        $this->onQueue(AnswerWhatsApp::QUEUE);
        $this->afterCommit();
    }

    public function handle(Gateway $gateway): void
    {
        $taken = WhatsAppMessage::query()->whereKey($this->message->id)->where('status', MessageStatus::Queued)
            ->update(['status' => MessageStatus::Sending, 'attempts' => $this->message->attempts + 1]);

        if ($taken === 0) {
            return;
        }

        $message = $this->message->refresh();

        try {
            $id = $gateway->send(Recipient::of($message->conversation()->firstOrFail()), $message->payload ?? []);
        } catch (GatewayError $e) {
            $again = $e->retry && $message->attempts < self::MAX_ATTEMPTS;
            $message->update([
                'status' => $again ? MessageStatus::Queued : MessageStatus::Failed, 'error' => mb_substr($e->getMessage(), 0, 190),
                // It may hold personal values, and nothing sends it again.
                'payload' => $again || Simulator::isOn() ? $message->payload : null,
            ]);

            if ($again) {
                $this->release(5 * 3 ** ($message->attempts - 1));
            } else {
                report($e);
            }

            return;
        }

        $message->update([
            'status' => MessageStatus::Sent, 'provider_message_id' => $id, 'sent_at' => now(), 'error' => null,
            // The simulator's page draws the chat from it.
            'payload' => Simulator::isOn() ? $message->payload : null,
        ]);
    }
}
