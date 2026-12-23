<?php

namespace App\Listeners;

use App\Enums\DriverDocument;
use App\Enums\DriverStatus;
use App\Events\DriverPaperRead;
use App\Events\DriverReviewed;
use App\Filament\Resources\Drivers\DriverResource;
use App\Filament\Support\StaffTray;
use App\Jobs\AnswerWhatsApp;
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
        $chat = WhatsAppConversation::of($event->reading->driver);

        // Photographed in the app: it shows the answer itself.
        if ($event->reading->document !== DriverDocument::DriverForm || ! ($chat->state['reading'] ?? false)) {
            return;
        }

        $chat->update(['state' => array_diff_key($chat->state ?? [], ['reading' => true]) ?: null]);
        $this->bot->showCurrent($chat);

        if ($event->reading->needsStaff()) {
            StaffTray::send(
                __('logistics.notify.unread', ['phone' => (string) $chat->phone_e164], 'ar'), __('logistics.notify.unread_hint', [], 'ar'),
                'heroicon-o-document-text', 'warning', __('logistics.notify.open', [], 'ar'),
                DriverResource::getUrl('view', ['record' => $event->reading->driver], panel: 'admin'),
            );
        }
    }

    public function handleReviewed(DriverReviewed $event): void
    {
        $driver = $event->driver;
        $chat = WhatsAppConversation::of($driver);

        if (! $chat || ! in_array($driver->status, [DriverStatus::Approved, DriverStatus::Rejected], true)) {
            return;
        }

        $once = "driver:{$driver->id}:{$driver->status->value}:{$driver->reviewed_at?->timestamp}";
        $name = (string) $driver->full_name;

        // They came for a load, from the link in the group: straight back to it.
        $load = $chat->state['load'] ?? null;
        $chat->update(['state' => array_diff_key($chat->state ?? [], ['load' => true, 'paper' => true]) ?: null]);

        $this->bot->inItsLanguage($chat, fn () => $driver->status === DriverStatus::Approved
            ? $this->messenger->tell($chat, Reply::text(__('bot.approved', ['name' => $name]))->buttons([$load ? "load.show:{$load}" : 'load.list' => __($load ? 'bot.buttons.show_load' : 'bot.buttons.loads')]), Template::Approved, [$name], $once, (string) $load)
            : $this->messenger->tell($chat, Reply::text(__('bot.sent_back', ['reason' => (string) $driver->rejection_reason]))
                ->buttons(['reg.fix' => __('bot.buttons.fix'), 'human' => __('bot.buttons.human')]),
                Template::SentBack, [$name, (string) $driver->rejection_reason], $once));
    }
}
