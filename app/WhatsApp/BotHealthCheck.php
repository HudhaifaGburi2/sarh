<?php

namespace App\WhatsApp;

use App\Enums\MessageStatus;
use App\Models\WhatsAppMessage;
use Spatie\Health\Checks\Check;
use Spatie\Health\Checks\Result;

/** For the server health panel and the alert e-mails: the bot can speak, and nobody waits for it. */
final class BotHealthCheck extends Check
{
    public function run(): Result
    {
        $recent = fn () => WhatsAppMessage::query()->where('created_at', '>', now()->subDay());
        $waiting = $recent()->whereIn('status', [MessageStatus::Received, MessageStatus::Queued, MessageStatus::Sending])->where('created_at', '<', now()->subMinutes(5))->count();
        $refused = $recent()->where('status', MessageStatus::Queued)->where('error', 'like', 'WhatsApp refused%')->latest('updated_at')->value('error');
        $failed = WhatsAppMessage::query()->where('status', MessageStatus::Failed)->where('updated_at', '>', now()->subHour())->count();
        $result = Result::make()->meta(['waiting' => $waiting, 'failed' => $failed])->shortSummary("{$waiting} waiting, {$failed} failed");

        return match (true) {
            ! app(Gateway::class)->isReady() => $result->failed('The WhatsApp bot is on, but its number or token is missing.'),
            // It says why at once; the messages go out by themselves when it is put right.
            $refused !== null => $result->failed("WhatsApp takes no messages from us: {$refused} Run php artisan whatsapp:check."),
            $waiting > 0 => $result->failed("{$waiting} WhatsApp messages have waited more than 5 minutes. Look at the queue \"whatsapp\" in Horizon."),
            $failed >= 5 => $result->failed("{$failed} WhatsApp messages failed in the last hour. The token may have expired: see message_log.error."),
            default => $result->ok(),
        };
    }
}
