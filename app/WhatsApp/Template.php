<?php

namespace App\WhatsApp;

/**
 * Messages Meta must approve, for when the driver has not written for 24 hours. The texts are
 * in lang/{ar,en}/bot.php under "templates"; `php artisan whatsapp:templates` sends them to Meta.
 */
enum Template: string
{
    case Approved = 'driver_approved';
    case SentBack = 'driver_sent_back';
    case SharePhone = 'driver_share_phone';
    case NewLoad = 'load_new';
    case PlaceOffered = 'load_place_offered';
    case TripGiven = 'trip_given';
    case TripTomorrow = 'trip_loading_tomorrow';
    case TripLoaded = 'trip_loaded';
    case TripCancelled = 'trip_cancelled';
    case TripWaiting = 'trip_paper_missing';
    case DriverPaid = 'driver_paid';
    case TruckLeft = 'merchant_truck_left';
    case TruckArrived = 'merchant_truck_arrived';
    case TruckDelivered = 'merchant_truck_delivered';

    /** What Meta charges by. News of a load nobody asked for is marketing, four times the price. */
    public function category(): string
    {
        return $this === self::NewLoad ? 'marketing' : 'utility';
    }

    /**
     * The buttons under the text: our id => title. The id travels with each message, so the
     * same button works in a template and in a reply.
     *
     * @param  string  $about  the load's number or the trip's tracking number
     * @return array<string, string>
     */
    public function buttons(string $locale, string $about = ''): array
    {
        $title = fn (string $button): string => __("bot.buttons.{$button}", [], $locale);

        return match ($this) {
            self::NewLoad => ["load.show:{$about}" => $title('show_load'), 'load.quiet' => $title('quiet')],
            self::PlaceOffered => ["load.take:{$about}" => $title('take'), "load.leave:{$about}" => $title('decline')],
            self::TruckLeft, self::TruckArrived, self::TruckDelivered => ["buy.truck:{$about}" => $title('truck'), 'buy.quiet' => $title('updates_off')],
            self::DriverPaid => ['human' => $title('human')],
            self::TripGiven, self::TripLoaded, self::TripWaiting => ["trip.show:{$about}" => $title('my_trip'), 'human' => $title('human')],
            self::TripTomorrow => ["trip.show:{$about}" => $title('my_trip'), "trip.leave:{$about}" => $title('leave_trip')],
            self::TripCancelled => ['load.list' => $title('loads'), 'human' => $title('human')],
            self::SentBack => ['reg.fix' => __('bot.buttons.fix', [], $locale), 'human' => __('bot.buttons.human', [], $locale)],
            default => [],
        };
    }

    public function body(string $locale): string
    {
        return __("bot.templates.{$this->value}.body", [], $locale);
    }

    /** @return list<string> examples for Meta's reviewer, one for each {{n}} */
    public function examples(string $locale): array
    {
        /** @var list<string>|string $examples */
        $examples = __("bot.templates.{$this->value}.examples", [], $locale);

        return is_array($examples) ? $examples : [];
    }

    /**
     * @param  list<string>  $values  for {{1}}, {{2}} …
     * @return array<string, mixed> Meta's message object
     */
    public function toMeta(array $values, string $locale, string $about = ''): array
    {
        // Meta refuses line breaks, tabs and long runs of spaces inside a value.
        $parameters = array_map(fn (string $value): array => ['type' => 'text', 'text' => mb_substr(trim((string) preg_replace('/\s+/u', ' ', $value)), 0, 300) ?: '-'], $values);
        $components = $parameters === [] ? [] : [['type' => 'body', 'parameters' => $parameters]];

        foreach (array_keys($this->buttons($locale, $about)) as $index => $id) {
            $components[] = ['type' => 'button', 'sub_type' => 'quick_reply', 'index' => (string) $index, 'parameters' => [['type' => 'payload', 'payload' => $id]]];
        }

        return ['type' => 'template', 'template' => ['name' => $this->value, 'language' => ['code' => $locale], 'components' => $components]];
    }

    /** @return array<string, mixed> for Meta's approval */
    public function definition(string $locale): array
    {
        $buttons = $this === self::SharePhone
            ? [['type' => 'REQUEST_CONTACT_INFO']]
            : array_map(fn (string $title): array => ['type' => 'QUICK_REPLY', 'text' => $title], array_values($this->buttons($locale)));

        return [
            'name' => $this->value,
            'language' => $locale,
            'category' => strtoupper($this->category()),
            'components' => [
                ['type' => 'BODY', 'text' => $this->body($locale), ...$this->examples($locale) !== [] ? ['example' => ['body_text' => [$this->examples($locale)]]] : []],
                ...$buttons === [] ? [] : [['type' => 'BUTTONS', 'buttons' => $buttons]],
            ],
        ];
    }

    /** @param list<string> $values */
    public function preview(array $values, string $locale): string
    {
        return strtr($this->body($locale), collect($values)->mapWithKeys(fn (string $value, int $i): array => ['{{'.($i + 1).'}}' => $value])->all());
    }
}
