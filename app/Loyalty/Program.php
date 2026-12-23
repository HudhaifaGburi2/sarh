<?php

namespace App\Loyalty;

use App\Enums\PlaceStatus;
use App\Enums\PointReason;
use App\Enums\ShipmentStatus;
use App\Models\Driver;
use App\Models\LoadPlace;
use App\Models\Shipment;
use App\Settings\LoyaltySettings;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/** The rules of the loyalty program as the owner set them (ADR 0017). */
final class Program
{
    public function __construct(private readonly LoyaltySettings $settings) {}

    public function isOpen(): bool
    {
        return $this->settings->is_open;
    }

    public function name(?string $locale = null): string
    {
        return ($locale ?? app()->getLocale()) === 'ar' || blank($this->settings->name_en) ? $this->settings->name_ar : $this->settings->name_en;
    }

    public function points(PointReason $reason): int
    {
        return max(0, (int) ($this->settings->points[$reason->value] ?? 0));
    }

    /** @return non-empty-list<Level> from the first to the highest */
    public function levels(): array
    {
        $rows = collect($this->settings->levels)->sortBy(fn (array $row): int => (int) $row['trips'])->values();

        return $rows->map(fn (array $row, int $i): Level => Level::from($i + 1, $row))->all() ?: [Level::from(1, ['name_ar' => $this->settings->name_ar, 'name_en' => $this->settings->name_en, 'trips' => 0])];
    }

    public function levelFor(int $trips): Level
    {
        $levels = $this->levels();

        return collect($levels)->last(fn (Level $level): bool => $level->trips <= $trips) ?? $levels[0];
    }

    public function standing(Driver $driver): Standing
    {
        $trips = self::trips($driver);
        $level = $this->levelFor($trips);

        return new Standing($level, $trips, $this->levels()[$level->number] ?? null, $level->earlyMinutes > 0 ? $this->heldUntil($driver) : null);
    }

    /**
     * The day a driver who cancelled late too often goes ahead of others again, or null when nothing holds them back.
     * Only what they did themselves counts, not a place their company gave up, and not what our staff excused.
     */
    private function heldUntil(Driver $driver): ?Carbon
    {
        [$limit, $days] = [$this->settings->late_limit, $this->settings->late_days];

        if ($limit < 1) {
            return null;
        }

        $first = LoadPlace::query()->where('driver_id', $driver->id)->where('is_late', true)->whereIn('status', [PlaceStatus::Left, PlaceStatus::NoShow])
            ->where('ended_at', '>', now()->subDays($days))->latest('ended_at')->skip($limit - 1)->first();

        return $first?->ended_at->copy()->addDays($days);
    }

    /** Was the truck on the road on one of the days that earn more? Both days count whole. */
    public function isHoliday(CarbonInterface $from, CarbonInterface $to): bool
    {
        $tz = (string) config('sarh.display_timezone');
        [$from, $to] = [$from->copy()->setTimezone($tz)->toDateString(), $to->copy()->setTimezone($tz)->toDateString()];

        return collect($this->settings->holidays)->contains(fn (array $days): bool => $days['from'] <= $to && $days['to'] >= $from);
    }

    /** When a load that opens now is open to drivers of every level, or null when it is from the start. */
    public function openToAllAt(CarbonInterface $opened): ?Carbon
    {
        $head = max(array_map(fn (Level $level): int => $level->earlyMinutes, $this->levels()));

        return $this->isOpen() && $head > 0 ? Carbon::instance($opened)->addMinutes($head) : null;
    }

    /**
     * The moments at which a load opens for more drivers, after the first. The last is when it opens to everybody.
     *
     * @return list<Carbon>
     */
    public function openings(Carbon $openToAll): array
    {
        return collect($this->levels())->map(fn (Level $level): int => $level->earlyMinutes)->push(0)->unique()->sortDesc()->skip(1)
            ->map(fn (int $minutes): Carbon => $openToAll->copy()->subMinutes($minutes))->values()->all();
    }

    /** Closed trips in the last 12 months. */
    public static function trips(Driver $driver): int
    {
        return Shipment::query()->where('driver_id', $driver->id)->where('status', ShipmentStatus::Closed)->where('closed_at', '>', now()->subYear())->count();
    }
}
