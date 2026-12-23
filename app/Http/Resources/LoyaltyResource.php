<?php

namespace App\Http\Resources;

use App\Enums\PointReason;
use App\Loyalty\Invitations;
use App\Loyalty\Level;
use App\Loyalty\Points;
use App\Loyalty\Program;
use App\Models\Driver;
use App\Models\LoyaltyEntry;
use App\Models\LoyaltyRequest;
use App\Models\LoyaltyReward;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A driver's page in the loyalty program. What rewards and points cost us is not in it.
 *
 * @mixin Driver
 */
class LoyaltyResource extends JsonResource
{
    /** Lines of the history. The balance counts all of them. */
    private const LINES = 40;

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Driver $driver */
        $driver = $this->resource;
        $program = app(Program::class);
        $standing = $program->standing($driver);
        $points = Points::of($driver);

        return [
            'program' => $program->name(),
            'points' => $points,
            'level' => ['number' => $standing->level->number, 'name' => $standing->level->name(), 'gains' => $standing->level->gains(early: ! $standing->heldUntil)],
            'held' => $standing->heldUntil ? __('loyalty.app.held', ['date' => $standing->heldUntil->setTimezone((string) config('sarh.display_timezone'))->locale(app()->getLocale() === 'ar' ? 'ar_IQ' : 'en')->translatedFormat('j F')]) : null,
            'trips' => trans_choice('loyalty.trips', $standing->trips),
            'next' => $standing->next ? [
                'name' => $standing->next->name(),
                'left' => trans_choice('loyalty.trips', $standing->tripsLeft()),
                'percent' => (int) floor(100 * ($standing->trips - $standing->level->trips) / max(1, $standing->next->trips - $standing->level->trips)),
            ] : null,
            'levels' => array_map(fn (Level $level): array => [
                'number' => $level->number, 'name' => $level->name(), 'gains' => $level->gains(),
                'from' => $level->trips > 0 ? __('loyalty.app.from', ['trips' => trans_choice('loyalty.trips', $level->trips)]) : __('loyalty.app.start'),
            ], $program->levels()),
            'earn' => collect(PointReason::earned())->filter(fn (PointReason $reason): bool => $program->points($reason) > 0)
                ->map(fn (PointReason $reason): array => ['reason' => $reason->value, 'text' => __("loyalty.how.{$reason->value}"), 'points' => $program->points($reason)])->values(),
            'rewards' => LoyaltyReward::query()->offered()->orderBy('points')->orderBy('id')->get()->map(fn (LoyaltyReward $reward): array => [
                'id' => $reward->id, 'name' => $reward->name(), 'icon' => $reward->kind->icon(), 'kind' => $reward->kind->getLabel(),
                'points' => Points::text($reward->points), 'price' => $reward->points, 'stock' => $reward->stock,
                'missing' => $reward->points > $points ? __('loyalty.app.missing', ['points' => Points::text($reward->points - $points)]) : null,
            ]),
            'requests' => $driver->loyaltyRequests()->with('reward')->latest('id')->limit(10)->get()->map(fn (LoyaltyRequest $choice): array => [
                'id' => $choice->id, 'name' => $choice->reward->name(), 'points' => Points::text($choice->points), 'at' => $choice->created_at->toIso8601String(),
                'status' => ['value' => $choice->status->value, 'label' => $choice->status->label()], 'note' => $choice->note, 'can_cancel' => $choice->status->canCancel(),
            ]),
            'history' => $driver->loyaltyEntries()->with(['shipment', 'request.reward'])->latest('id')->limit(self::LINES)->get()->map(fn (LoyaltyEntry $line): array => [
                'id' => $line->id, 'points' => $line->points, 'text' => $line->reason->label(), 'at' => $line->created_at->toIso8601String(),
                // Another driver's trip is not theirs to see.
                'about' => $line->note ?? $line->request?->reward->name() ?? ($line->reason === PointReason::Invite ? null : $line->shipment?->tracking_no),
            ]),
            // Nothing to promise while an invitation earns nothing.
            'invite' => $program->points(PointReason::Invite) > 0 ? ['link' => Invitations::link($driver), 'points' => Points::text($program->points(PointReason::Invite))] : null,
        ];
    }
}
