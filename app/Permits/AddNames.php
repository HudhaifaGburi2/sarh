<?php

namespace App\Permits;

use App\Certificates\Sheet\SheetNotRead;
use App\Drivers\DriverSheet;
use App\Enums\PermitStatus;
use App\Enums\Refusal;
use App\Models\Driver;
use App\Models\DriverPrivateDetail;
use App\Models\PermitList;
use App\Models\PermitName;
use App\Support\Refused;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/** Puts drivers in a برقية that was not sent yet: from the trader's Excel file, or from our own drivers. The same person twice is one name. */
final class AddNames
{
    /**
     * @return array{added: int, repeated: int}
     *
     * @throws SheetNotRead|Refused
     */
    public function fromFile(PermitList $list, string $path): array
    {
        return $this->add($list, TraderFile::read($path));
    }

    /**
     * @param  Collection<int, Driver>  $drivers
     * @return array{added: int, repeated: int}
     *
     * @throws Refused
     */
    public function fromDrivers(PermitList $list, Collection $drivers): array
    {
        $drivers->loadMissing(['user', 'vehicle', 'organization', 'privateDetails']);

        return $this->add($list, $drivers->map(fn (Driver $driver): array => array_filter(array_combine(DriverSheet::FORM, DriverSheet::row($driver, DriverSheet::FORM)), filled(...)))->all());
    }

    /**
     * Corrects what the trader wrote. Whom the permit is for does not change once the factory has the list.
     *
     * @param  array<string, string|null>  $details
     *
     * @throws Refused
     */
    public function correct(PermitName $name, array $details): void
    {
        $details = array_filter(array_intersect_key($details, array_flip(DriverSheet::FORM)), filled(...));
        $hash = isset($details['national_id']) ? DriverPrivateDetail::hash($details['national_id']) : null;

        if ($name->list->status !== PermitStatus::Draft && $name->national_id_hash !== null && $hash !== $name->national_id_hash) {
            throw new Refused(Refusal::PermitSent);
        }
        if ($hash !== null && $name->list->names()->whereKeyNot($name->id)->where('national_id_hash', $hash)->exists()) {
            throw new Refused(Refusal::PermitTwice);
        }

        $name->update(self::written($details));
        // It may be what kept them from having a file.
        if ($name->list->status === PermitStatus::Approved) {
            RegisterDrivers::dispatch($name->permit_list_id);
        }
    }

    /**
     * @param  array<string, string>  $details
     * @return array<string, mixed>
     */
    private static function written(array $details): array
    {
        return [
            'full_name' => $details['full_name'], 'details' => $details,
            'plate' => trim(($details['plate_number'] ?? '').' '.($details['plate_letter'] ?? '').' '.($details['plate_region_code'] ?? '')) ?: null,
        ];
    }

    /**
     * @param  array<int, array<string, string>>  $drivers
     * @return array{added: int, repeated: int}
     */
    private function add(PermitList $list, array $drivers): array
    {
        return DB::transaction(function () use ($list, $drivers): array {
            $list = PermitList::query()->lockForUpdate()->findOrFail($list->id);

            if ($list->status !== PermitStatus::Draft) {
                throw new Refused(Refusal::PermitSent);
            }

            $known = array_flip($list->names()->whereNotNull('national_id_hash')->pluck('national_id_hash')->all());
            $added = 0;

            foreach ($drivers as $details) {
                $hash = isset($details['national_id']) ? DriverPrivateDetail::hash($details['national_id']) : null;

                if ($hash === null || ! isset($known[$hash])) {
                    $list->names()->create(self::written($details));
                    $added++;
                }
                if ($hash !== null) {
                    $known[$hash] = true;
                }
            }

            return ['added' => $added, 'repeated' => count($drivers) - $added];
        });
    }
}
