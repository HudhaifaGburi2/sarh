<?php

namespace App\Listeners;

use App\Customs\Pack;
use App\Customs\PackItem;
use App\Enums\ClearanceStatus;
use App\Enums\ShipmentStatus;
use App\Events\ClearanceMoved;
use App\Events\ShipmentMoved;
use App\Filament\Resources\CustomsClearances\CustomsClearanceResource;
use App\Filament\Support\StaffTray;
use App\Models\CustomsClearance;
use Illuminate\Contracts\Queue\ShouldQueue;

/** The office hears of customs only when a truck would wait: a question, a refusal, or a file that is not ready at the border. */
class NotifyStaffOfCustoms implements ShouldQueue
{
    public function handleClearanceMoved(ClearanceMoved $event): void
    {
        $clearance = $event->clearance;

        // Whoever cancels a file by hand knows it; a cancelled trip takes its files with it.
        if (! $event->byStaff && $clearance->status === ClearanceStatus::Cancelled && $event->from !== ClearanceStatus::Collecting) {
            $this->send($clearance, 'withdraw', (string) $clearance->declaration_no, 'warning');
        } elseif (! $event->byStaff && in_array($clearance->status, [ClearanceStatus::Query, ClearanceStatus::Rejected], true)) {
            $this->send($clearance, $clearance->status->value, $clearance->remark, $clearance->status === ClearanceStatus::Query ? 'warning' : 'danger');
        }
    }

    public function handleShipmentMoved(ShipmentMoved $event): void
    {
        // Its file stays "cleared", with what it cost; the declaration still has to be withdrawn.
        if ($event->event->to_status === ShipmentStatus::Cancelled) {
            $event->shipment->clearances()->where('status', ClearanceStatus::Cleared)->with(['border', 'shipment'])->get()
                ->each(fn (CustomsClearance $clearance) => $this->send($clearance, 'withdraw', (string) $clearance->declaration_no, 'warning'));
        }
        if ($event->event->to_status !== ShipmentStatus::AtBorder) {
            return;
        }

        $event->shipment->clearances()->whereIn('status', [ClearanceStatus::Collecting, ClearanceStatus::Query, ClearanceStatus::Rejected])->with(['border', ...Pack::RELATIONS])->get()
            ->each(function (CustomsClearance $clearance): void {
                $missing = (new Pack($clearance))->missing()->map(fn (PackItem $item): string => $item->kind->label('ar'))->implode('، ');
                $this->send($clearance, 'at_border', implode(' · ', array_filter([$clearance->status->label('ar'), $missing ? __('customs.notify.missing', ['papers' => $missing], 'ar') : null])), 'danger');
            });
    }

    private function send(CustomsClearance $clearance, string $what, ?string $text, string $color): void
    {
        StaffTray::send(
            __("customs.notify.{$what}", ['tracking' => $clearance->shipment->tracking_no], 'ar'), implode(' · ', array_filter([$clearance->border->name, $text])),
            'heroicon-o-building-library', $color, __('customs.notify.open', [], 'ar'), CustomsClearanceResource::getUrl('view', ['record' => $clearance], panel: 'admin'),
        );
    }
}
