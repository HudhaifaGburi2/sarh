<?php

namespace App\Http\Resources;

use App\Enums\LoadStatus;
use App\Enums\PlaceStatus;
use App\Enums\Refusal;
use App\Enums\Source;
use App\Loads\Eligibility;
use App\Loads\GroupMessage;
use App\Loads\LoadBoard;
use App\Models\Driver;
use App\Models\Load;
use App\Models\LoadPlace;
use App\Support\Money;
use App\Support\Origin;
use App\Support\Refused;
use App\Support\Weight;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A load as a driver sees it before taking it: towns and countries, never the customer's or
 * the site's name.
 *
 * @mixin Load
 */
class DriverLoadResource extends JsonResource
{
    private bool $withRefusal = false;

    public function __construct(Load $load, private readonly Driver $driver)
    {
        parent::__construct($load);
    }

    /** Also says what stands between this driver and the load. */
    public function withRefusal(): self
    {
        $this->withRefusal = true;

        return $this;
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Load $load */
        $load = $this->resource;
        $locale = app()->getLocale();
        $place = LoadBoard::lastPlace($load, $this->driver);
        $isDone = (bool) $place?->isDone();
        $place = $isDone ? null : $place;
        $isOpen = $load->status->isRunning() && ! $load->isOver();
        $refused = $this->withRefusal && $isOpen && $place?->status !== PlaceStatus::Taken
            ? ($isDone ? new Refused(Refusal::HadPlace) : Eligibility::refusal($this->driver, $load, new Origin($this->driver->user, Source::App))) : null;

        return [
            'number' => $load->id,
            'state' => match (true) {
                $load->status === LoadStatus::Cancelled => 'cancelled',
                ! $isOpen => 'closed',
                $load->freePlaces() === 0 => 'full',
                default => 'open',
            },
            'product' => $load->product->localized('name')->text,
            'from' => GroupMessage::place($load->loadingSite, $locale),
            'to' => GroupMessage::place($load->destination, $locale),
            'dates' => GroupMessage::dates($load, $locale),
            'trucks_needed' => $load->trucks_needed,
            'trucks_free' => $load->freePlaces(),
            'weight' => Weight::label($load->planned_kg_per_truck),
            'total' => $load->show_total_quantity ? Weight::label($load->total_quantity_kg) ?: null : null,
            // A cargo company's pay goes to the company, and we do not tell its driver how much.
            'pay' => $this->driver->organization_id !== null ? null : self::pay($load->driver_fee, $load->driver_fee_currency, $load->driver_rate),
            'note' => $load->note,
            'place' => $place ? $this->place($place) : null,
            'refusal' => $this->when($this->withRefusal, $refused ? ['reason' => $refused->reason->value, 'message' => $refused->text()] : null),
        ];
    }

    /**
     * "1,250 دولار", or by the ton "30 دولار للطن (نحو 1,020 دولار)" until the truck was weighed.
     *
     * @return array{amount: float, currency: string, text: string}|null
     */
    public static function pay(string|float|null $amount, string $currency, string|float|null $rate = null, bool $isEstimate = true): ?array
    {
        $text = fn (string|float $of): string => __("driver.load.currency.{$currency}", ['amount' => Money::number($of)]);

        return $amount === null ? null : [
            'amount' => (float) $amount,
            'currency' => $currency,
            'text' => $rate === null ? $text($amount) : __('driver.load.by_ton.'.($isEstimate ? 'estimate' : 'weighed'), ['rate' => $text($rate), 'amount' => $text($amount)]),
        ];
    }

    /** @return array<string, mixed> */
    private function place(LoadPlace $place): array
    {
        return [
            // An offer whose time has run out is passed on within the minute.
            'status' => $place->status === PlaceStatus::Offered && ! $place->isOfferOpen() ? 'expired' : $place->status->value,
            'position' => $place->status === PlaceStatus::Waiting ? LoadBoard::position($place) : null,
            'answer_by' => $place->isOfferOpen() ? $place->offer_expires_at?->toIso8601String() : null,
        ];
    }
}
