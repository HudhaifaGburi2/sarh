<?php

namespace App\Certificates;

use App\Certificates\Sheet\SheetForSite;
use App\Enums\CertificateStatus;
use App\Enums\OrderStatus;
use App\Enums\PermitStatus;
use App\Enums\ShipmentStatus;
use App\Enums\SiteType;
use App\Models\LoadingCertificate;
use App\Models\Order;
use App\Models\Organization;
use App\Models\PermitList;
use App\Models\SheetImport;
use App\Models\Shipment;
use App\Models\Site;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/** What a manufacturer sees: the trucks that load at its sites and the certificates it gave them, never another's. */
final class Yard
{
    /** @return Collection<int, Site> where it loads our trucks */
    public static function sites(Organization $company): Collection
    {
        return $company->sites()->where('type', SiteType::Manufacturer)->orderBy('name')->get();
    }

    /** @return Collection<int, Shipment> trucks that wait for a certificate, by loading day */
    public static function trucks(Organization $company): Collection
    {
        $site = self::sites($company)->first();

        return $site === null ? new Collection : SheetForSite::waiting($site)->with(['driver', 'vehicle', 'product', 'loadingSite', 'destination', 'order.merchant', 'certificate'])
            ->orderBy('planned_loading_on')->orderBy('id')->limit(200)->get();
    }

    /** @return Collection<int, Order> what we bought for a client there and is not all delivered yet */
    public static function orders(Organization $company): Collection
    {
        return Order::query()->whereIn('loading_site_id', self::places($company))->whereIn('status', [OrderStatus::Confirmed, OrderStatus::InProgress])->with(['merchant', 'product'])->latest('id')->limit(100)->get();
    }

    /** @return Collection<int, Shipment> trucks with a driver that have not loaded yet: those the factory asks a security permit for (ADR 0029) */
    public static function coming(Organization $company): Collection
    {
        return Shipment::query()->whereIn('loading_site_id', self::places($company))->whereIn('status', [ShipmentStatus::Assigned, ShipmentStatus::AtLoading])->whereNotNull('driver_id')
            ->with(['driver', 'product', 'order.merchant', 'order.product'])->orderBy('planned_loading_on')->orderBy('id')->limit(500)->get();
    }

    /** @return Collection<int, PermitList> البرقيات it has from us and that are not over; those it still has to submit first */
    public static function permits(Organization $company): Collection
    {
        return PermitList::query()->whereIn('loading_site_id', self::places($company))
            ->where(fn (Builder $any) => $any->where('status', PermitStatus::Sent)->orWhere(fn (Builder $running) => $running->current()))
            ->with(['merchant', 'loadingSite'])->withCount(['names', 'names as refused_count' => fn (Builder $name) => $name->whereNotNull('refused_at')])
            ->orderByRaw("status = 'approved'")->latest('id')->limit(100)->get();
    }

    /** @return Collection<int, LoadingCertificate> newest first */
    public static function certificates(Organization $company): Collection
    {
        return LoadingCertificate::query()->with(['shipment.product', 'shipment.driver'])->where('status', '!=', CertificateStatus::Void)
            ->whereHas('shipment', fn (Builder $trip) => $trip->whereIn('loading_site_id', self::places($company)))->latest('id')->limit(100)->get();
    }

    /** @return Collection<int, SheetImport> the files it sent, or we uploaded for it */
    public static function sheets(Organization $company): Collection
    {
        return SheetImport::query()->with('loadingSite')->whereIn('loading_site_id', self::places($company))->latest('id')->limit(20)->get();
    }

    /** @return Builder<Site> also those that were deleted since */
    private static function places(Organization $company): Builder
    {
        return Site::withTrashed()->select('id')->where('organization_id', $company->id);
    }
}
