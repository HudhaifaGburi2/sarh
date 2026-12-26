<?php

namespace App\Listeners;

use App\Events\CompanyApproved;
use App\Jobs\AnswerWhatsApp;
use App\Models\WhatsAppConversation;
use App\WhatsApp\Bot\Bot;
use App\WhatsApp\Messenger;
use App\WhatsApp\Reply;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * The company was approved: said in its chat while that is open, a day after its last message. Later there is
 * no template for it, and staff have the invitation to send themselves.
 */
class TellCompany implements ShouldQueue
{
    public string $queue = AnswerWhatsApp::QUEUE;

    public function __construct(private readonly Bot $bot, private readonly Messenger $messenger) {}

    public function handle(CompanyApproved $event): void
    {
        if (! config('sarh.features.whatsapp_bot')) {
            return;
        }

        foreach ($event->company->users as $person) {
            $chat = WhatsAppConversation::query()->where('user_id', $person->id)->first();

            $chat && $this->bot->inItsLanguage($chat, fn () => $this->messenger->tell($chat,
                Reply::text(__('bot.factory.approved', ['name' => $event->company->name]))->link(__('bot.buttons.account'), url('/'.app()->getLocale().'/account')),
                null, [], "company:{$event->company->id}:approved:{$person->id}"));
        }
    }
}
