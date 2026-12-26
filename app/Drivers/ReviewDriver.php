<?php

namespace App\Drivers;

use App\Drivers\Reading\DriverPapers;
use App\Enums\DriverStatus;
use App\Enums\Refusal;
use App\Events\DriverReviewed;
use App\Models\Driver;
use App\Models\User;
use App\Support\Refused;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Staff decisions on a driver's file. */
final class ReviewDriver
{
    public static function canApprove(Driver $driver): bool
    {
        return $driver->status !== DriverStatus::Approved && DriverProfile::missingDetails($driver) === [];
    }

    public function approve(Driver $driver, User $staff): void
    {
        DriverLocked::unless(self::canApprove($driver));
        $this->decide($driver, DriverStatus::Approved, $staff);
        $driver->user->forceFill(['suspended_at' => null])->save();
    }

    /**
     * Sent back with a reason the driver sees; they correct the file and send it again.
     *
     * @throws Refused for a driver on a trip: until it ends they report its steps, which a file sent back does not allow
     */
    public function reject(Driver $driver, User $staff, string $reason): void
    {
        if ($driver->liveTrip()) {
            throw new Refused(Refusal::Busy);
        }

        $this->decide($driver, DriverStatus::Rejected, $staff, $reason);
        $driver->user->forceFill(['suspended_at' => null])->save();
    }

    /** Stops the driver at once, on every phone they are signed in on. */
    public function suspend(Driver $driver, User $staff, string $reason): void
    {
        $this->decide($driver, DriverStatus::Suspended, $staff, $reason);
        $driver->user->forceFill(['suspended_at' => now(), 'remember_token' => Str::random(60)])->save();
    }

    /**
     * Removes the file, its photos and, when nothing else uses them, the truck and the account
     * with its news and phones.
     *
     * @throws Refused for a driver who has been on a load: their trips are part of our books
     */
    public function delete(Driver $driver): void
    {
        if ($driver->shipments()->exists() || $driver->places()->exists()) {
            throw new Refused(Refusal::HasTrips);
        }

        DB::transaction(function () use ($driver): void {
            $user = $driver->user;
            $vehicle = $driver->vehicle;
            $driver->delete();

            if ($vehicle && ! $vehicle->drivers()->exists()) {
                $vehicle->delete();
            }

            if (! $user->isStaff() && ! $user->organizations()->exists()) {
                // Tied to the account without a foreign key, so the database does not take them along.
                $user->notifications()->delete();
                $user->pushSubscriptions()->delete();
                $user->delete();
            }
        });
    }

    private function decide(Driver $driver, DriverStatus $status, User $staff, ?string $reason = null): void
    {
        $driver->update([
            'status' => $status,
            'rejection_reason' => $reason,
            'is_available' => $status === DriverStatus::Approved,
            'reviewed_by' => $staff->id,
            'reviewed_at' => now(),
        ]);

        DriverPapers::close($driver);
        DriverReviewed::dispatch($driver);
    }
}
