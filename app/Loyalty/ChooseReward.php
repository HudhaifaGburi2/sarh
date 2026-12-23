<?php

namespace App\Loyalty;

use App\Enums\PointReason;
use App\Enums\Refusal;
use App\Events\RewardChosen;
use App\Models\Driver;
use App\Models\LoyaltyEntry;
use App\Models\LoyaltyRequest;
use App\Models\LoyaltyReward;
use App\Support\Once;
use App\Support\Origin;
use App\Support\Refused;

/** A driver spends points on a reward. The points are taken at once, so they cannot be spent twice. */
final class ChooseReward
{
    public function __construct(private readonly Program $program) {}

    /**
     * @param  int|null  $shown  the points the driver said yes to: never more is taken
     *
     * @throws Refused
     */
    public function __invoke(Driver $driver, LoyaltyReward $reward, Origin $by, ?int $shown = null): LoyaltyRequest
    {
        return Once::run($by, 'loyalty.choose', function () use ($driver, $reward, $by, $shown): LoyaltyRequest {
            // Always the driver first, then the reward.
            $driver = Driver::query()->lockForUpdate()->findOrFail($driver->id);
            $reward = LoyaltyReward::query()->offered()->lockForUpdate()->find($reward->id);

            if (! $reward || ! $this->program->isOpen()) {
                throw new Refused(Refusal::NoReward);
            }
            if ($shown !== null && $shown !== $reward->points) {
                throw new Refused(Refusal::RewardChanged, ['points' => Points::text($reward->points)]);
            }
            if (($missing = $reward->points - Points::of($driver)) > 0) {
                throw new Refused(Refusal::FewPoints, ['points' => Points::text($missing)]);
            }

            if ($reward->stock !== null) {
                $reward->decrement('stock');
            }

            $request = LoyaltyRequest::query()->create(['driver_id' => $driver->id, 'loyalty_reward_id' => $reward->id, 'points' => $reward->points, 'cost_usd' => $reward->cost_usd]);
            LoyaltyEntry::query()->create(['driver_id' => $driver->id, 'reason' => PointReason::Reward, 'points' => -$reward->points, 'loyalty_request_id' => $request->id, 'created_by' => $by->user?->id]);
            RewardChosen::dispatch($request);

            return $request;
        });
    }
}
