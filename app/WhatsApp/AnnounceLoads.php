<?php

namespace App\WhatsApp;

use App\Enums\DriverStatus;
use App\Enums\LoadAudience;
use App\Enums\LoadStatus;
use App\Enums\MessageStatus;
use App\Enums\Source;
use App\Loads\Eligibility;
use App\Loads\GroupMessage;
use App\Loads\LoadBoard;
use App\Models\Driver;
use App\Models\Load;
use App\Models\WhatsAppConversation;
use App\Models\WhatsAppMessage;
use App\Permits\Permits;
use App\Settings\BotSettings;
use App\Support\Origin;
use App\Support\QuietHours;
use App\WhatsApp\Bot\Bot;
use App\WhatsApp\Bot\Cards;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Tells drivers of a load that the group's free link did not fill. Each message to a closed
 * chat is marketing and costs about four replies, so it goes to a few drivers for each free
 * place, then to the next few when places are still left, and stops at a monthly limit.
 */
final class AnnounceLoads
{
    public function __construct(private readonly BotSettings $settings, private readonly Bot $bot, private readonly Messenger $messenger) {}

    /** Every few minutes. What was sent is in the log, so running it again sends nothing twice. */
    public function __invoke(): int
    {
        if (! $this->settings->announce || QuietHours::isNow()) {
            return 0;
        }

        $sent = 0;

        foreach (Load::query()->with(LoadBoard::RELATIONS)->where('status', LoadStatus::Open)->onBoard()->orderBy('opened_at')->get() as $load) {
            $sent += $this->announce($load);
        }

        return $sent;
    }

    private function announce(Load $load): int
    {
        // Drivers staff chose by name are not reached by the group's text: they hear at once, all of them.
        $isChosen = $load->audience === LoadAudience::Chosen;
        $count = $load->freePlaces() * $this->settings->announce_per_place;

        if ($count === 0 || (! $isChosen && ! $this->isDue($load))) {
            return 0;
        }

        return $this->drivers($load)->when(! $isChosen, fn (Collection $drivers): Collection => $drivers->take($count))
            ->filter(fn (Driver $driver): bool => $this->tell($driver, $load))->count();
    }

    /** Hours have passed since it opened, or since the last round. A night does not add up to several rounds. */
    private function isDue(Load $load): bool
    {
        $last = WhatsAppMessage::query()->where('dedupe_key', 'like', "load:{$load->id}:%")->max('created_at');

        return Carbon::parse($last ?? $load->opened_at)->addHours($this->settings->announce_after_hours)->lte(now());
    }

    /** @return Collection<int, Driver> who can take it now and has not heard of it, the open (cheap) chats first */
    private function drivers(Load $load): Collection
    {
        $chats = WhatsAppConversation::query()->whereNotNull('user_id')->whereNull('loads_opt_out_at')
            ->whereNotIn('id', WhatsAppMessage::query()->where('dedupe_key', 'like', "load:{$load->id}:%")->select('conversation_id'))
            ->orderByDesc('last_inbound_at')->pluck('user_id')->flip();

        return Driver::query()->with(['user', 'vehicle', 'organization', 'products', 'privateDetails'])
            ->where('status', DriverStatus::Approved)->where('is_available', true)->whereIn('user_id', $chats->keys())
            ->tap(fn (Builder $drivers) => Permits::candidates($drivers, $load))
            // Someone who gave it up, or waits for it, knows.
            ->whereDoesntHave('places', fn (Builder $place) => $place->where('load_id', $load->id))
            ->get()
            ->filter(fn (Driver $driver): bool => Eligibility::refusal($driver, $load, new Origin($driver->user, Source::WhatsApp)) === null)
            ->sortBy(fn (Driver $driver): int => (int) $chats[$driver->user_id])->values();
    }

    private function tell(Driver $driver, Load $load): bool
    {
        $chat = WhatsAppConversation::of($driver);

        if (! $chat || (! $chat->isWindowOpen() && $this->paidThisMonth() >= $this->settings->announce_monthly_limit)) {
            return false;
        }

        $this->bot->inItsLanguage($chat, function () use ($chat, $driver, $load): void {
            $locale = app()->getLocale();
            $card = Cards::load($load, $driver)->after(__('bot.loads.new'));
            // Nobody asked for this one, so the way to stop them is on it, as on the template.
            $card = $card->buttons([...array_slice($card->buttons, 0, 2, true), 'load.quiet' => __('bot.buttons.quiet')]);
            $this->messenger->tell($chat, $card, Template::NewLoad, [
                (string) $load->id, $load->product->localized('name')->text, GroupMessage::place($load->loadingSite, $locale),
                GroupMessage::place($load->destination, $locale), GroupMessage::dates($load, $locale),
            ], "load:{$load->id}:{$driver->id}", (string) $load->id);
        });

        return true;
    }

    private function paidThisMonth(): int
    {
        return WhatsAppMessage::query()->where('template', Template::NewLoad->value)->where('status', '!=', MessageStatus::Failed)
            ->where('created_at', '>=', Carbon::now((string) config('sarh.display_timezone'))->startOfMonth()->utc())->count();
    }
}
