<?php

namespace App\Filament\Resources\Shipments\Pages;

use App\Enums\CertificateStatus;
use App\Enums\ShipmentStatus;
use App\Enums\SiteType;
use App\Filament\Resources\Shipments\ShipmentResource;
use App\Models\Shipment;
use App\Shipments\LateTrips;
use Closure;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

/** Every truck, with a tab for each thing that waits for the office. */
class ListShipments extends ListRecords
{
    protected static string $resource = ShipmentResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }

    /** @return array<string, Tab> */
    public function getTabs(): array
    {
        return [
            'all' => Tab::make(__('shipments.tabs.all')),
            'live' => self::tab('live', fn (Builder $query) => $query->scopes(['live'])),
            'late' => self::tab('late', app(LateTrips::class)->only(...), 'danger'),
            'to_weigh' => self::tab('to_weigh', fn (Builder $query) => $query->whereNotIn('status', [ShipmentStatus::Cancelled, ShipmentStatus::Closed])->where(fn (Builder $any) => $any
                ->whereHas('weighSlip', fn (Builder $slip) => $slip->whereNull('confirmed_at'))
                // Paid by the ton and delivered: somebody has to type the weight, even without a photo.
                ->orWhere(fn (Builder $trip) => $trip->where('status', ShipmentStatus::Delivered)->whereNotNull('driver_rate')->whereDoesntHave('weighSlip'))), 'warning'),
            'to_confirm' => self::tab('to_confirm', fn (Builder $query) => $query->where('status', ShipmentStatus::Delivered)->whereNull('delivery_confirmed_at'), 'warning'),
            'pay_due' => self::tab('pay_due', fn (Builder $query) => $query->scopes(['payDue']), 'warning'),
            'to_close' => self::tab('to_close', fn (Builder $query) => $query->where('status', ShipmentStatus::Delivered)->whereNotNull('delivery_confirmed_at')
                ->where(fn (Builder $pay) => $pay->whereNull('driver_rate')->orWhereHas('weighSlip', fn (Builder $slip) => $slip->whereNotNull('confirmed_at')))
                ->where(fn (Builder $papers) => $papers
                    ->whereHas('certificate', fn (Builder $certificate) => $certificate->where('status', CertificateStatus::Confirmed))
                    ->orWhereDoesntHave('loadingSite', fn (Builder $site) => $site->where('type', SiteType::Manufacturer)))),
        ];
    }

    private static function tab(string $name, Closure $only, string $color = 'gray'): Tab
    {
        return Tab::make(__("shipments.tabs.{$name}"))->modifyQueryUsing($only)
            ->badge(fn (): ?string => (string) (Shipment::query()->tap($only)->count() ?: '') ?: null)->badgeColor($color);
    }
}
