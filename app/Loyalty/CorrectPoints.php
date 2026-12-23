<?php

namespace App\Loyalty;

use App\Enums\PointReason;
use App\Enums\Refusal;
use App\Models\Driver;
use App\Models\LoyaltyEntry;
use App\Models\User;
use App\Support\Refused;
use Illuminate\Support\Facades\DB;

/** Our staff put a mistake right with a new line and the reason, which the driver reads too. */
final class CorrectPoints
{
    /** @throws Refused when the driver would owe us points */
    public function __invoke(Driver $driver, int $points, string $note, User $by): LoyaltyEntry
    {
        return DB::transaction(function () use ($driver, $points, $note, $by): LoyaltyEntry {
            $driver = Driver::query()->lockForUpdate()->findOrFail($driver->id);
            $has = Points::of($driver);

            if ($points < 0 && $has + $points < 0) {
                throw new Refused(Refusal::FewPoints, ['points' => Points::text(-($has + $points))]);
            }

            return LoyaltyEntry::query()->create(['driver_id' => $driver->id, 'reason' => PointReason::Correction, 'points' => $points, 'note' => $note, 'created_by' => $by->id]);
        }, attempts: 3);
    }
}
