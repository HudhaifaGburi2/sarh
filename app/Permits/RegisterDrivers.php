<?php

namespace App\Permits;

use App\Drivers\DriverProfile;
use App\Enums\DriverDocument;
use App\Enums\DriverStatus;
use App\Enums\Governorate;
use App\Enums\PermitStatus;
use App\Enums\ProductFamily;
use App\Models\Driver;
use App\Models\DriverPrivateDetail;
use App\Models\PermitList;
use App\Models\PermitName;
use App\Models\User;
use App\Support\PersonName;
use App\Support\Phone;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Gives the drivers of an approved برقية who are new to us a file, from what the trader sent, so that they can sign in with
 * their phone and take a load. They are here for the trader (via_trader): our own loads open to them once staff approve them.
 * A name that cannot have a file stays in the برقية and says why. Asking twice changes nothing.
 */
final class RegisterDrivers implements ShouldQueue
{
    use Queueable;

    public int $timeout = 600;

    public int $tries = 2;

    public function __construct(private readonly int $list)
    {
        $this->afterCommit();
    }

    public function handle(DriverProfile $profile): void
    {
        $list = PermitList::query()->findOrFail($this->list);

        if ($list->status === PermitStatus::Approved) {
            $list->names()->whereNull('refused_at')->lazyById(100)->each(fn (PermitName $name) => $name->update(['problem' => $this->register($name, $list, $profile)]));
        }
    }

    /** @return string|null a key of permits.problem, with the rows of the form it is about after a colon */
    private function register(PermitName $name, PermitList $list, DriverProfile $profile): ?string
    {
        $its = $name->details;

        if ($name->national_id_hash === null) {
            return 'national_id';
        }
        if ($known = DriverPrivateDetail::query()->where('national_id_hash', $name->national_id_hash)->first()) {
            return $known->driver->status === DriverStatus::Approved ? null : 'not_approved';
        }

        $isIraqi = preg_match('/^\d{12}$/', $its['national_id']) === 1;
        $phone = Phone::e164($its['phone'] ?? null, $isIraqi ? 'IQ' : 'SY');

        if ($phone === null) {
            return 'phone';
        }

        $user = User::query()->where('phone_e164', $phone)->first();

        if ($user && (! $user->isPhoneUser() || $user->driver()->exists())) {
            return 'phone_used';
        }

        try {
            DB::transaction(function () use ($user, $phone, $its, $isIraqi, $list, $profile): void {
                $user ??= User::query()->create(['phone_e164' => $phone, 'name' => $its['full_name'], 'locale' => 'ar']);
                $driver = Driver::query()->create(['user_id' => $user->id, 'full_name' => $its['full_name'], 'country_iso3' => $isIraqi ? 'IRQ' : 'SYR']);
                $profile->savePaper($driver, DriverDocument::DriverForm, [...$its, 'governorate' => self::governorate($its['governorate'] ?? null)]);
                $driver->syncDestinations($list->axis->countries());
                $driver->forceFill(['status' => DriverStatus::Approved, 'via_trader' => true, 'is_available' => true, 'carries' => ProductFamily::sold(), 'submitted_at' => now()])->save();
            });
        } catch (ValidationException $e) {
            // Which rows of the form, so that staff can ask the trader for them.
            return mb_substr('details:'.implode(',', array_keys($e->errors())), 0, 300);
        } catch (UniqueConstraintViolationException) {
            return 'details';
        }

        return null;
    }

    private static function governorate(?string $written): ?string
    {
        return array_find(Governorate::cases(), fn (Governorate $one): bool => $one->value === $written || PersonName::plain(__("logistics.governorates.{$one->value}", [], 'ar')) === PersonName::plain((string) $written))?->value;
    }
}
