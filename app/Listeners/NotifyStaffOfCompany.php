<?php

namespace App\Listeners;

use App\Events\CompanyRegistered;
use App\Filament\Resources\Organizations\OrganizationResource;
use App\Filament\Support\StaffTray;
use App\Models\Product;
use App\Support\Countries;
use Illuminate\Contracts\Queue\ShouldQueue;

/** A company waits for approval: the bell of everyone who runs the transport. */
class NotifyStaffOfCompany implements ShouldQueue
{
    public function handle(CompanyRegistered $event): void
    {
        $company = $event->company;
        $site = $company->sites()->with('products')->oldest('id')->first();

        StaffTray::send(
            __('register.notify.title', ['type' => __("logistics.organization_type.{$company->type->value}", [], 'ar'), 'name' => $company->name], 'ar'),
            implode(' · ', array_filter([$site->city ?? Countries::name($company->country_iso3, 'ar'), ...($site?->products->map(fn (Product $product): string => $product->localized('name', 'ar')->text)->all() ?? []), $site?->other_products])),
            'heroicon-o-building-office-2', 'warning',
            __('logistics.notify.open', [], 'ar'),
            OrganizationResource::getUrl('view', ['record' => $company], panel: 'admin'),
        );
    }
}
