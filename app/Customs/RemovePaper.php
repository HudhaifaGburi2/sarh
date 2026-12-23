<?php

namespace App\Customs;

use App\Enums\ShipmentEventType;
use App\Models\CustomsClearance;
use App\Models\CustomsPaper;
use App\Shipments\Journal;
use App\Support\Origin;
use Illuminate\Support\Facades\DB;

/** Takes a wrong file out again. Our staff take out any; a company only what it put in itself. */
final class RemovePaper
{
    public function __invoke(CustomsClearance $clearance, int $paperId, Origin $by): CustomsPaper
    {
        return DB::transaction(function () use ($clearance, $paperId, $by): CustomsPaper {
            $clearance->loadMissing('shipment');
            $paper = CustomsPaper::query()
                ->where(fn ($any) => $any->where('customs_clearance_id', $clearance->id)
                    ->when($by->isStaff() && $clearance->shipment->order_id, fn ($or) => $or->orWhere('order_id', $clearance->shipment->order_id)))
                ->when(! $by->isStaff(), fn ($own) => $own->where('source', $by->source))
                ->findOrFail($paperId);

            $paper->delete();
            Journal::write($clearance->shipment, ShipmentEventType::Customs, $by, ['note' => __('customs.actions.removed', [], 'ar').': '.$paper->kind->label('ar')]);

            return $paper;
        });
    }
}
