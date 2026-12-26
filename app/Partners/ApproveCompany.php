<?php

namespace App\Partners;

use App\Enums\OrganizationStatus;
use App\Events\CompanyApproved;
use App\Models\Organization;
use App\Models\User;
use App\Support\WhatsApp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Staff know this company: its account opens, and orders can name a factory (ADR 0031). */
final class ApproveCompany
{
    public function __invoke(Organization $company, User $by): void
    {
        DB::transaction(function () use ($company, $by): void {
            if (Organization::query()->lockForUpdate()->findOrFail($company->id)->status !== OrganizationStatus::Pending) {
                return;
            }

            $company->update(['status' => OrganizationStatus::Approved]);
            activity('partners')->performedOn($company)->causedBy($by)->event('approved')->log('approved');
            DB::afterCommit(fn () => CompanyApproved::dispatch($company));
        });
    }

    /** Opens WhatsApp with the news written, for staff to send themselves. */
    public static function message(Organization $company): ?string
    {
        return $company->contact_phone_e164 === null ? null : WhatsApp::to($company->contact_phone_e164, __('register.admin.message', [
            'name' => $company->contact_name, 'company' => $company->name, 'url' => url('/ar/account'),
        ], 'ar'));
    }

    /** Another one of its kind with this name or phone: staff may have made it before it registered, and its orders are there. */
    public static function twin(Organization $company): ?Organization
    {
        return Organization::query()->where('type', $company->type)->whereKeyNot($company->id)
            ->where(fn (Builder $any) => $any->where('name', $company->name)
                ->when($company->contact_phone_e164, fn (Builder $same, string $phone) => $same->orWhere('contact_phone_e164', $phone)))
            ->oldest('id')->first();
    }
}
