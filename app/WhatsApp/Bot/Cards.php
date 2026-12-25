<?php

namespace App\WhatsApp\Bot;

use App\Enums\PaperState;
use App\Enums\Refusal;
use App\Enums\ShipmentPaperKind;
use App\Enums\ShipmentStatus;
use App\Http\Resources\DriverLoadResource;
use App\Http\Resources\TripResource;
use App\Models\Driver;
use App\Models\Load;
use App\Models\Shipment;
use App\Shipments\TripRules;
use App\WhatsApp\Reply;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * A load and a trip as one message, with the buttons for what the driver can do about it now.
 * The same data the driver app shows, so the two never disagree on what a driver may see.
 */
final class Cards
{
    public static function load(Load $load, Driver $driver): Reply
    {
        $data = (new DriverLoadResource($load, $driver))->withRefusal()->resolve(new Request);
        $number = $load->id;
        $lines = self::lines([
            __('bot.loads.title', ['number' => $number, 'product' => $data['product']]),
            __('bot.loads.route', ['from' => $data['from'], 'to' => $data['to']]),
            __('bot.loads.dates', ['dates' => $data['dates']]),
            $data['weight'] ? __('bot.loads.weight', ['weight' => $data['weight']]) : null,
            $data['pay'] ? __('bot.loads.pay', ['pay' => $data['pay']['text']]) : null,
            $data['note'],
        ]);
        $place = $data['place']['status'] ?? null;
        $isRunning = in_array($data['state'], ['open', 'full'], true);
        $more = ['load.list' => __('bot.buttons.loads'), 'human' => __('bot.buttons.human')];

        [$end, $buttons] = match (true) {
            ! $isRunning => [__("bot.loads.{$data['state']}"), $more],
            $place === 'offered' => [__('bot.loads.offered', ['time' => self::time($data['place']['answer_by'])]), [
                "load.take:{$number}" => __('bot.buttons.take'), "load.leave:{$number}" => __('bot.buttons.decline'),
            ]],
            $place === 'waiting' => [__('bot.loads.waiting', ['position' => $data['place']['position']]), ["load.leave:{$number}" => __('bot.buttons.stop_waiting'), ...$more]],
            $data['refusal'] !== null => [self::refusal($data['refusal']), [...self::wayOut($data['refusal']['reason'], $number), ...$more]],
            $data['state'] === 'full' => [__('bot.loads.full'), ["load.wait:{$number}" => __('bot.buttons.wait'), ...$more]],
            default => [trans_choice('bot.loads.free', $data['trucks_free'], ['needed' => $data['trucks_needed']]), ["load.take:{$number}" => __('bot.buttons.take'), ...$more]],
        };

        return Reply::text("{$lines}\n\n{$end}")->buttons($buttons);
    }

    public static function trip(Shipment $trip): Reply
    {
        $data = (new TripResource($trip->loadMissing(TripResource::RELATIONS)))->resolve(new Request);
        $tracking = $trip->tracking_no;
        // Where the driver is going now. The other end only makes the message longer.
        $isBefore = ! TripRules::isLoaded($trip);
        $needsReceipt = $data['receipt'] !== null && $data['receipt']['state'] === PaperState::Wanted->value;
        $wantsSlip = ($data['weigh_slip']['state'] ?? null) === PaperState::Wanted->value;
        $waitsForCertificate = in_array($data['certificate']['state'] ?? '', [PaperState::Wanted->value, PaperState::Again->value], true);
        $site = $data[$isBefore ? 'from' : 'to'];
        $lines = self::lines([
            __('bot.trip.title', ['number' => $trip->load_id ?? $tracking, 'product' => $data['product']]),
            __('bot.loads.route', ['from' => $data['from']['place'], 'to' => $data['to']['place']]),
            $isBefore && $data['loading_on'] ? __('bot.loads.dates', ['dates' => $data['loading_on']]) : null,
            $isBefore && $data['weight'] ? __('bot.loads.weight', ['weight' => $data['weight']]) : null,
            $data['pay'] ? __('bot.loads.pay', ['pay' => $data['pay']['text']]) : null,
            '',
            __($isBefore ? 'bot.trip.loading_at' : 'bot.trip.delivery_at', ['site' => $site['name']]),
            $site['contact'] ? __('bot.trip.contact', ['name' => $site['contact']]) : null,
            // Without spaces and on its own line: WhatsApp makes it a number to tap.
            $site['phone'] ? str_replace(' ', '', $site['phone']) : null,
            $site['map'],
            '',
            __('bot.trip.status', ['status' => $data['status']['label']]),
            // The paper the trip waits for: البوجر until they drive off, the receipt at the customer.
            ! $trip->status->isAfter(ShipmentStatus::Departed) && trans()->has($paper = 'bot.trip.certificate.'.($data['certificate']['state'] ?? '')) ? __($paper) : null,
            // One thing at a time: البوجر first, and nobody is held up for the slip of القبان.
            $wantsSlip && ! $waitsForCertificate && ! $trip->status->isAfter(ShipmentStatus::Departed) ? __('bot.trip.weigh_slip') : null,
            $needsReceipt ? __('bot.trip.receipt') : null,
        ]);
        $buttons = [
            ...$data['next'] ? ["trip.{$data['next']['value']}:{$tracking}" => __("bot.trip.steps.{$data['next']['value']}")] : [],
            ...$needsReceipt ? ["trip.unsigned:{$tracking}" => __('bot.buttons.no_receipt')] : [],
            ...$data['can_leave'] ? ["trip.leave:{$tracking}" => __('bot.buttons.leave_trip')] : [],
        ];

        return Reply::text($lines)->buttons([
            ...$buttons,
            // Only where there is room: "talk to staff" stays. At the customer it would be taken for the receipt.
            ...$wantsSlip && ! $needsReceipt && count($buttons) < Reply::MAX_BUTTONS - 1 ? ["trip.slip:{$tracking}" => __('bot.buttons.weigh_slip')] : [],
            'human' => __('bot.buttons.human'),
        ]);
    }

    /** The trip is over. A receipt that was missing can still come. */
    public static function delivered(Shipment $trip): Reply
    {
        $hasReceipt = $trip->paper(ShipmentPaperKind::Receipt) !== null;
        $text = __('bot.trip.delivered', ['number' => $trip->load_id ?? $trip->tracking_no]);

        return Reply::text($hasReceipt ? $text : $text."\n".__('bot.trip.receipt_later'))
            ->buttons(['load.list' => __('bot.buttons.loads'), 'human' => __('bot.buttons.human')]);
    }

    /** 14:30 in Baghdad, with the day when it is not today. */
    public static function time(string|Carbon|null $at): string
    {
        $at = Carbon::parse($at)->timezone((string) config('sarh.display_timezone'));

        return $at->isToday() ? $at->format('H:i') : __('bot.loads.tomorrow_at', ['time' => $at->format('H:i')]);
    }

    /** @param array{reason: string, message: string} $refusal */
    private static function refusal(array $refusal): string
    {
        // The app's sentence names the app's own buttons; the chat has others.
        return trans()->has($key = "bot.refused.{$refusal['reason']}") ? __($key) : $refusal['message'];
    }

    /** @return array<string, string> the button that puts it right */
    private static function wayOut(string $reason, int $number): array
    {
        return match (Refusal::from($reason)) {
            Refusal::NotAvailable => ["load.available:{$number}" => __('bot.buttons.available')],
            Refusal::ExpiredDocument => ['reg.papers' => __('bot.buttons.papers')],
            Refusal::Busy => ['menu' => __('bot.buttons.my_trip')],
            default => [],
        };
    }

    /** @param list<string|null> $lines an empty text is an empty line */
    private static function lines(array $lines): string
    {
        return implode("\n", array_filter($lines, fn (?string $line): bool => $line !== null));
    }
}
