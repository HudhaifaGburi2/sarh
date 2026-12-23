<?php

namespace App\Listeners;

use App\Enums\DriverDocument;
use App\Enums\DriverStatus;
use App\Events\DriverPaperRead;
use App\Events\DriverReviewed;
use App\Jobs\AnswerWhatsApp;
use App\Models\Driver;
use App\Models\WhatsAppConversation;
use App\WhatsApp\Bot\Bot;
use App\WhatsApp\Messenger;
use App\WhatsApp\Reply;
use App\WhatsApp\Template;
use Illuminate\Contracts\Queue\ShouldQueue;

/** News for a driver who uses the chat. Someone who never wrote to the bot hears nothing from it. */
class TellDriverOnWhatsApp implements ShouldQueue
{
    public string $queue = AnswerWhatsApp::QUEUE;

    public function __construct(private readonly Bot $bot, private readonly Messenger $messenger) {}

    public function handlePaperRead(DriverPaperRead $event): void
    {
        $chat = $this->chat($event->reading->driver);

        // Photographed in the app: it shows the answer itself.
        if ($event->reading->document !== DriverDocument::DriverForm || ! ($chat->state['reading'] ?? false)) {
            return;
        }

        $chat->update(['state' => array_diff_key($chat->state ?? [], ['reading' => true]) ?: null]);
        $this->bot->showCurrent($chat);
    }

    public function handleReviewed(DriverReviewed $event): void
    {
        $driver = $event->driver;
        $chat = $this->chat($driver);

        if (! $chat || ! in_array($driver->status, [DriverStatus::Approved, DriverStatus::Rejected], true)) {
            return;
        }

        $once = "driver:{$driver->id}:{$driver->status->value}:{$driver->reviewed_at?->timestamp}";
        $name = (string) $driver->full_name;

        $this->bot->inItsLanguage($chat, fn () => $driver->status === DriverStatus::Approved
            ? $this->messenger->tell($chat, Reply::text(__('bot.approved', ['name' => $name])), Template::Approved, [$name], $once)
            : $this->messenger->tell($chat, Reply::text(__('bot.sent_back', ['reason' => (string) $driver->rejection_reason]))
                ->buttons(['reg.fix' => __('bot.buttons.fix'), 'human' => __('bot.buttons.human')]),
                Template::SentBack, [$name, (string) $driver->rejection_reason], $once));
    }

    private function chat(Driver $driver): ?WhatsAppConversation
    {
        return config('sarh.features.whatsapp_bot') ? WhatsAppConversation::query()->where('user_id', $driver->user_id)->first() : null;
    }
}
