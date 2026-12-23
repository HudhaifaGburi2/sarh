<?php

namespace App\Http\Controllers;

use App\Enums\OrganizationType;
use App\Enums\ShipmentPaperKind;
use App\Merchants\MerchantAccount;
use App\Merchants\MerchantOrders;
use App\Models\Order;
use App\Models\Organization;
use App\Models\User;
use App\Partners\PartnerPage;
use App\Partners\Partners;
use App\PhoneLogin\PhoneLogin;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The account area of the website (ADR 0016): merchants, cargo companies and manufacturers sign in
 * by phone and see their own company. The pages themselves are App\Livewire\Account.
 */
class AccountController extends Controller
{
    /** The sign-in, or the first page of the first company. */
    public function __invoke(): View|RedirectResponse
    {
        abort_unless(self::isOpen(), 404);
        $user = self::user();

        if (! $user) {
            return view('pages.account.sign-in');
        }

        MerchantAccount::claim($user);
        $company = Partners::of($user)->first();

        return $company ? redirect()->route('account.page', [$company, self::firstPage($company)->value]) : view('pages.account.empty', ['user' => $user]);
    }

    public function page(int $company, string $page): View|RedirectResponse
    {
        if (! self::user()) {
            return $this->signInFirst();
        }

        $company = $this->company($company);
        $page = PartnerPage::tryFrom($page);
        abort_unless(in_array($page, PartnerPage::of($company->type), true), 404);

        return view('pages.account.company', ['company' => $company, 'companies' => Partners::of(self::user()), 'page' => $page, 'screen' => $page->component(), 'with' => []]);
    }

    /** One truck of a merchant's order. */
    public function truck(int $company, string $tracking): View|RedirectResponse
    {
        if (! self::user()) {
            return $this->signInFirst();
        }

        $company = $this->company($company, OrganizationType::Merchant);
        abort_unless(MerchantOrders::truck($company, $tracking) !== null, 404);

        return view('pages.account.company', [
            'company' => $company, 'companies' => Partners::of(self::user()), 'page' => PartnerPage::Orders, 'screen' => 'account.truck', 'with' => ['tracking' => $tracking],
        ]);
    }

    /** The photo of the paper the merchant's own people signed. */
    public function receipt(int $company, string $tracking): StreamedResponse
    {
        $trip = MerchantOrders::truck($this->company($company, OrganizationType::Merchant), $tracking) ?? abort(404);
        $photo = $trip->paper(ShipmentPaperKind::Receipt)?->photo() ?? abort(404);

        return Storage::disk($photo->disk)->response($photo->getPathRelativeToRoot(), "{$tracking}-{$photo->file_name}", [
            'Cache-Control' => 'no-store, private', 'X-Robots-Tag' => 'noindex',
        ]);
    }

    public function signOut(): RedirectResponse
    {
        PhoneLogin::signOut();

        return redirect()->route('account');
    }

    /** Shown in the menu and after a request only when a merchant can really sign in. */
    public static function isOpen(): bool
    {
        return config('sarh.features.client_portal') && app(PhoneLogin::class)->isOpen();
    }

    private static function user(): ?User
    {
        $user = auth()->user();

        return $user instanceof User && $user->isPhoneUser() ? $user : null;
    }

    private function signInFirst(): RedirectResponse
    {
        abort_unless(self::isOpen(), 404);

        return redirect()->route('account');
    }

    /** Someone else's company looks like one that does not exist. */
    private function company(int $id, ?OrganizationType $type = null): Organization
    {
        abort_unless(self::isOpen(), 404);
        $company = Partners::find(self::user(), $id);

        return $company && ($type === null || $company->type === $type) ? $company : abort(404);
    }

    /** A new merchant has requests before there is an order to look at. */
    private static function firstPage(Organization $company): PartnerPage
    {
        $hasOrders = $company->type !== OrganizationType::Merchant || Order::query()->where('merchant_id', $company->id)->exists();

        return $hasOrders ? PartnerPage::of($company->type)[0] : PartnerPage::Requests;
    }
}
