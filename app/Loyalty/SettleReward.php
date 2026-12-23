<?php

namespace App\Loyalty;

use App\Enums\PointReason;
use App\Enums\Refusal;
use App\Enums\RewardStatus;
use App\Events\RewardSettled;
use App\Models\LoyaltyEntry;
use App\Models\LoyaltyRequest;
use App\Models\LoyaltyReward;
use App\Support\Origin;
use App\Support\Refused;
use Illuminate\Support\Facades\DB;

/** What becomes of a chosen reward: requested › approved › given, or refused or called off, and the points go back. */
final class SettleReward
{
    /** @throws Refused */
    public function approve(LoyaltyRequest $request, Origin $by, ?string $note = null): LoyaltyRequest
    {
        return $this->change($request, RewardStatus::Approved, [RewardStatus::Requested], $by, $note);
    }

    /** It is in the driver's hands. @throws Refused */
    public function give(LoyaltyRequest $request, Origin $by, ?string $note = null): LoyaltyRequest
    {
        return $this->change($request, RewardStatus::Given, RewardStatus::open(), $by, $note);
    }

    /** @throws Refused */
    public function refuse(LoyaltyRequest $request, Origin $by, string $note): LoyaltyRequest
    {
        return $this->change($request, RewardStatus::Refused, RewardStatus::open(), $by, $note);
    }

    /** The driver changed their mind, before we said yes. @throws Refused */
    public function cancel(LoyaltyRequest $request, Origin $by): LoyaltyRequest
    {
        return $this->change($request, RewardStatus::Cancelled, [RewardStatus::Requested], $by, null);
    }

    /** @param list<RewardStatus> $from */
    private function change(LoyaltyRequest $request, RewardStatus $to, array $from, Origin $by, ?string $note): LoyaltyRequest
    {
        return DB::transaction(function () use ($request, $to, $from, $by, $note): LoyaltyRequest {
            $request = LoyaltyRequest::query()->lockForUpdate()->findOrFail($request->id);

            if (! in_array($request->status, $from, true)) {
                throw new Refused(Refusal::RewardSettled, ['status' => $request->status->getLabel()]);
            }

            $request->update([
                'status' => $to, 'note' => $note ?? $request->note, 'handled_by' => $by->isStaff() ? $by->user?->id : null, 'handled_at' => now(),
                'given_at' => $to === RewardStatus::Given ? now() : null,
            ]);

            if (! $to->isOpen() && $to !== RewardStatus::Given) {
                LoyaltyEntry::query()->create(['driver_id' => $request->driver_id, 'reason' => PointReason::GivenBack, 'points' => $request->points, 'loyalty_request_id' => $request->id, 'created_by' => $by->user?->id]);
                LoyaltyReward::withTrashed()->whereKey($request->loyalty_reward_id)->whereNotNull('stock')->increment('stock');
            }
            if ($by->isStaff()) {
                RewardSettled::dispatch($request);
            }

            return $request;
        }, attempts: 3);
    }
}
