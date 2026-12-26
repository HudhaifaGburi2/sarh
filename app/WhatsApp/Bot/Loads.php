<?php

namespace App\WhatsApp\Bot;

use App\Drivers\DriverProfile;
use App\Enums\DriverStatus;
use App\Enums\PlaceStatus;
use App\Loads\AcceptLoad;
use App\Loads\GroupMessage;
use App\Loads\JoinWaitingList;
use App\Loads\LeaveLoad;
use App\Loads\LoadBoard;
use App\Models\Driver;
use App\Models\Load;
use App\Support\Digits;
use App\Support\QuietHours;
use App\Support\Refused;
use App\WhatsApp\Incoming;
use App\WhatsApp\Reply;

/** The loads a driver can take: from the link in the group, by number, or from the list. */
final class Loads implements Flow
{
    public function __construct(
        private readonly AcceptLoad $accept,
        private readonly JoinWaitingList $join,
        private readonly LeaveLoad $leave,
        private readonly DriverProfile $profile,
        private readonly Registration $registration,
    ) {}

    public function prefix(): string
    {
        return 'load';
    }

    public function current(Chat $chat): ?Reply
    {
        $driver = $this->approved($chat);

        if (! $driver) {
            return null;
        }

        $loads = LoadBoard::for($driver);
        $first = $loads->first();

        return match (true) {
            ! $first => null,
            // An answer is waited for: that comes before the others.
            $loads->count() === 1, LoadBoard::place($first, $driver)?->status === PlaceStatus::Offered => Cards::load($first, $driver),
            default => $this->list($driver),
        };
    }

    public function input(Chat $chat, Incoming $incoming): Reply|false
    {
        if ($incoming->type !== 'text') {
            return false;
        }

        $text = $incoming->plain();

        // A number may be the answer to a question about the paper form; the words of the group's link are not.
        if ($chat->get('fix') !== null) {
            return preg_match('/^[^\d٠-٩]*(?:نقل[ةه]|\bload)\D{0,12}[\d٠-٩]{1,9}$/u', $text) && ($number = self::number($text)) !== null ? $this->asked($chat, $number) : false;
        }

        if (in_array($text, (array) __('bot.words.stop'), true)) {
            return $this->quiet($chat);
        }

        if (in_array($text, (array) __('bot.words.loads'), true) && ($driver = $this->approved($chat))) {
            return $this->list($driver);
        }

        // A merchant's bare number is no load.
        $number = $chat->isMerchant() && preg_match('/^#?[\d٠-٩]+$/u', $text) ? null : self::number($text);

        return $number === null ? false : $this->asked($chat, $number);
    }

    public function button(Chat $chat, string $action, string $value): Reply|false|null
    {
        if ($action === 'quiet') {
            return $this->quiet($chat);
        }

        if ($action === 'news') {
            $chat->conversation->update(['loads_opt_out_at' => null]);

            return Reply::text(__('bot.loads.news_on'))->buttons(['load.list' => __('bot.buttons.loads')]);
        }

        $driver = $this->approved($chat);

        if (! $driver) {
            return $action === 'show' ? $this->asked($chat, (int) $value) : false;
        }

        if ($action === 'list') {
            return $this->list($driver, max(0, (int) $value - 1));
        }

        $load = LoadBoard::find($driver, (int) $value);

        if (! $load) {
            return $this->gone();
        }

        try {
            return match ($action) {
                'take' => $this->take($chat, $load, $driver),
                'wait' => $this->wait($chat, $load, $driver),
                'leave' => $this->leave($chat, $load, $driver),
                'available' => $this->available($chat, $load, $driver),
                default => $this->show($load, $driver),
            };
        } catch (Refused) {
            // The card says why, and what is still possible: someone else took the last place.
            return Cards::load($load->refresh(), $driver->refresh());
        }
    }

    /** "أريد النقلة 125" from the group's link, "نقلة ١٢٥", or just the number. */
    private static function number(string $text): ?int
    {
        $text = Digits::latin($text);

        return preg_match('/(?:نقل[ةه]|\bload|\btrip)\D{0,12}(\d{1,9})(?!\d)/u', $text, $found) || preg_match('/^#?(\d{3,9})$/', $text, $found) ? (int) $found[1] : null;
    }

    private function asked(Chat $chat, int $number): Reply
    {
        $driver = $this->approved($chat);

        if (! $driver) {
            // Kept, so the approval can bring them back to it.
            $chat->put('load', $number);
            // Whoever wants a load is a driver.
            $chat->put('as', 'driver');
            $status = $chat->driver()?->status;
            $now = $this->registration->current($chat);

            return in_array($status, [DriverStatus::Submitted, DriverStatus::Suspended], true) ? $now : $now->after(__('bot.loads.register_first'));
        }

        $load = LoadBoard::find($driver, $number);

        return $load ? $this->show($load, $driver) : $this->gone();
    }

    private function show(Load $load, Driver $driver): Reply
    {
        $trip = $driver->liveTrip();

        return $trip?->load_id === $load->id ? Cards::trip($trip) : Cards::load($load, $driver);
    }

    private function take(Chat $chat, Load $load, Driver $driver): Reply
    {
        $place = ($this->accept)($load, $driver, $chat->origin());

        return Cards::trip($place->shipment()->firstOrFail())->after(__('bot.loads.taken'));
    }

    private function wait(Chat $chat, Load $load, Driver $driver): ?Reply
    {
        $place = ($this->join)($load, $driver, $chat->origin());

        // A place came free meanwhile: the news of it is on its way (TellDriverOfLoads), except at night, when it waits for the morning.
        return $place->status === PlaceStatus::Offered && ! QuietHours::isNow() ? null : Cards::load($load->refresh(), $driver);
    }

    private function leave(Chat $chat, Load $load, Driver $driver): Reply|false
    {
        $place = LoadBoard::place($load, $driver);

        // A taken place is given up from the trip, which asks first.
        if (! $place || $place->status === PlaceStatus::Taken) {
            return false;
        }

        ($this->leave)($place, $chat->origin());

        return Reply::text(__('bot.loads.left', ['number' => $load->id]))->buttons(['load.list' => __('bot.buttons.loads'), 'human' => __('bot.buttons.human')]);
    }

    private function available(Chat $chat, Load $load, Driver $driver): Reply
    {
        $this->profile->setAvailability($driver, true);

        return $this->show($load, $chat->refresh()->driver() ?? $driver);
    }

    private function list(Driver $driver, int $page = 0): Reply
    {
        $all = LoadBoard::for($driver);
        // The last row leads to the rest, when there is one.
        $size = $all->count() > Reply::MAX_ROWS ? Reply::MAX_ROWS - 1 : Reply::MAX_ROWS;
        // Later pages also need a row back.
        $from = $page === 0 ? 0 : $size + ($page - 1) * ($size - 1);
        $loads = $all->slice($from, $page === 0 ? $size : $size - 1);

        if ($all->isEmpty()) {
            return Reply::text(__('bot.loads.none'))->buttons(['reg.papers' => __('bot.buttons.papers'), 'human' => __('bot.buttons.human')]);
        }

        // An old button of a list that is shorter now.
        if ($loads->isEmpty()) {
            return $this->list($driver);
        }

        $rows = $loads->mapWithKeys(fn (Load $load): array => ["load.show:{$load->id}" => [
            $load->id.' · '.($load->destination->city ?: GroupMessage::place($load->destination, app()->getLocale())),
            implode(' · ', [$this->room($load, $driver), $load->product->localized('name')->text, GroupMessage::dates($load, app()->getLocale())]),
        ]])->all();

        return Reply::text(__('bot.loads.list'))->list(__('bot.buttons.choose'), [
            ...$rows, ...$all->count() > $from + $loads->count() ? ['load.list:'.($page + 2) => [__('bot.loads.more'), '']] : [],
            ...$page > 0 ? Navigation::back("load.list:{$page}") : [],
        ]);
    }

    /** The driver's own place comes first: a load can be full because it waits for their answer. */
    private function room(Load $load, Driver $driver): string
    {
        $place = $load->getAttribute('mine') ? LoadBoard::place($load, $driver)?->status : null;

        return match ($place) {
            PlaceStatus::Offered => __('bot.loads.held_short'),
            PlaceStatus::Waiting => __('bot.loads.waiting_short'),
            default => trans_choice('bot.loads.free_short', $load->freePlaces()),
        };
    }

    private function quiet(Chat $chat): Reply
    {
        $chat->conversation->update(['loads_opt_out_at' => now()]);

        return Reply::text(__('bot.loads.news_off'))->buttons(['load.news' => __('bot.buttons.news'), 'load.list' => __('bot.buttons.loads')]);
    }

    private function gone(): Reply
    {
        return Reply::text(__('bot.loads.gone'))->buttons(['load.list' => __('bot.buttons.loads'), 'human' => __('bot.buttons.human')]);
    }

    private function approved(Chat $chat): ?Driver
    {
        $driver = $chat->driver();

        return $driver?->status === DriverStatus::Approved ? $driver : null;
    }
}
