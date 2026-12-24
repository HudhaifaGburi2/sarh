<?php

namespace App\Customs;

use App\Enums\ShipmentEventType;
use App\Models\CustomsClearance;
use App\Models\Shipment;
use App\Shipments\Journal;
use App\Support\Digits;
use App\Support\Origin;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/** Puts the details of a customs file right, or gives it to another broker. Its status is for MoveClearance. */
final class UpdateClearance
{
    /** @param array{broker_id?: int|null, declaration_no?: string|null, fee_usd?: string|null, usual_usd?: string|null} $data */
    public function __invoke(CustomsClearance $clearance, Origin $by, array $data): CustomsClearance
    {
        return DB::transaction(function () use ($clearance, $by, $data): CustomsClearance {
            $shipment = Shipment::query()->lockForUpdate()->findOrFail($clearance->shipment_id);
            $clearance = CustomsClearance::query()->lockForUpdate()->findOrFail($clearance->id);
            $clearance->fill(Arr::only($data, ['broker_id', 'declaration_no', 'fee_usd', 'usual_usd']));
            $clearance->declaration_no = $clearance->declaration_no === null ? null : Digits::latin($clearance->declaration_no);

            if ($changed = array_keys($clearance->getDirty())) {
                $clearance->save();
                Journal::write($shipment, ShipmentEventType::Customs, $by, [
                    'note' => implode('، ', array_map(fn (string $field): string => __("customs.fields.{$field}", [], 'ar').': '.match ($field) {
                        'broker_id' => $clearance->broker()->value('name') ?? __('customs.fields.ourselves', [], 'ar'),
                        default => $clearance->getAttribute($field) ?? '—',
                    }, $changed)),
                    'site_id' => $clearance->border_site_id,
                ]);
            }

            return $clearance;
        }, attempts: 3);
    }
}
