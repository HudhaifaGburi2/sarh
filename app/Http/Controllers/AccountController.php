<?php

namespace App\Http\Controllers;

use App\Customs\BrokerDesk;
use App\Customs\Pack;
use App\Customs\PackFile;
use App\Enums\OrganizationType;
use App\Enums\ShipmentPaperKind;
use App\Merchants\MerchantAccount;
use App\Merchants\MerchantOrders;
use App\Models\CustomsClearance;
use App\Models\Order;
use App\Models\Organization;
use App\Models\User;
use App\Partners\AccountKind;
use App\Partners\PartnerPage;
use App\Partners\Partners;
use App\PhoneLogin\PhoneLogin;
use App\Sso\Provider;
use App\Support\PrivateFile;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The account area of the website (ADR 0016): merchants, cargo companies, manufacturers and brokers sign in
 * with Google or by phone and see their own company. The pages themselves are App\Livewire\Account.
 */
class AccountController extends Controller
{
    /** The kind of account they are registering, while Google and the phone come first. */
    public const AS_KEY = 'account.as';

    /** The sign-in, or the first page of the first company. */
    public function __invoke(): View|RedirectResponse
    {
        abort_unless(self::isOpen(), 404);
        $user = self::user();

        if (! $user) {
            return view('pages.account.sign-in');
        }

        if ($user->contactPhone() === null) {
            return redirect()->route('account.phone');
        }

        MerchantAccount::claim($user);
        $company = Partners::of($user)->first();
        $as = AccountKind::read(session()->pull(self::AS_KEY));

        return match (true) {
            $as !== null => redirect()->route('account.register', ['as' => $as->value]),
            $company !== null => redirect()->route('account.page', [$company, self::firstPage($company)->value]),
            $user->driver()->exists() && config('sarh.features.driver_app') && ! $user->organizations()->exists() => view('pages.account.driver', ['user' => $user]),
            // Nobody we know yet, or a company that we still check.
            default => redirect()->route('account.register', ($waiting = $user->organizations()->latest('organizations.id')->first()) ? ['as' => AccountKind::of($waiting->type)->value] : []),
        };
    }

    /** A new account: what kind, the phone and its code, then the short form of that kind (ADR 0030). */
    public function register(Request $request): View|RedirectResponse
    {
        abort_unless(self::isOpen(), 404);
        $user = self::user();

        if ($user && $user->contactPhone() === null) {
            return redirect()->route('account.phone');
        }

        return view('pages.account.register', ['user' => $user, 'as' => AccountKind::read($request->query('as'))->value ?? '']);
    }

    /** After Google: their phone, and the code when it is one we know (KeepPhone). */
    public function phone(): View|RedirectResponse
    {
        $user = self::user();

        return $user && $user->phone_e164 === null ? view('pages.account.phone', ['user' => $user]) : $this->signInFirst();
    }

    public function page(string $company, string $page): View|RedirectResponse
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
    public function truck(string $company, string $tracking): View|RedirectResponse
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
    public function receipt(string $company, string $tracking): StreamedResponse
    {
        $trip = MerchantOrders::truck($this->company($company, OrganizationType::Merchant), $tracking) ?? abort(404);
        $photo = $trip->paper(ShipmentPaperKind::Receipt)?->photo() ?? abort(404);

        return PrivateFile::show($photo, "{$tracking}-{$photo->file_name}");
    }

    /** A truck's customs file, for the broker who clears it. */
    public function clearance(string $company, string $clearance): View|RedirectResponse
    {
        if (! self::user()) {
            return $this->signInFirst();
        }

        $company = $this->company($company, OrganizationType::Broker);
        $clearance = BrokerDesk::byCode($company, $clearance) ?? abort(404);

        return view('pages.account.company', [
            'company' => $company, 'companies' => Partners::of(self::user()), 'page' => PartnerPage::Clearances, 'screen' => 'account.clearance', 'with' => ['clearance' => $clearance->id],
        ]);
    }

    /** One paper of it. The driver's own can be opened while the file is open, and each opening is logged. */
    public function customsPaper(string $company, string $clearance, string $paper, int $side = 1): StreamedResponse
    {
        [$clearance, $pack] = $this->customsPack($company, $clearance);
        $item = $pack->find($paper) ?? abort(404);
        $file = $item->files[$side - 1] ?? abort(404);

        if ($item->kind->isDrivers()) {
            activity('customs')->performedOn($clearance)->causedBy(self::user())->event('viewed_document')->withProperties(['document' => $item->kind->value])->log('viewed_document');
        }

        return PrivateFile::show($file, "{$clearance->shipment->tracking_no}-{$file->file_name}");
    }

    public function customsPackFile(string $company, string $clearance): BinaryFileResponse
    {
        [$clearance, $pack] = $this->customsPack($company, $clearance);
        $withDriver = $clearance->status->isOpen();

        activity('customs')->performedOn($clearance)->causedBy(self::user())->event('downloaded')->withProperties(['driver_papers' => $withDriver])->log('downloaded');

        return PackFile::download($clearance, $pack, app()->getLocale(), $withDriver);
    }

    /** @return array{0: CustomsClearance, 1: Pack} */
    private function customsPack(string $company, string $clearance): array
    {
        $clearance = BrokerDesk::byCode($this->company($company, OrganizationType::Broker), $clearance) ?? abort(404);

        return [$clearance, Pack::forBroker($clearance)];
    }

    /**
     * Links from before the codes (ADR 0032), such as /account/12/trucks/SH-261226-7K4Q in a WhatsApp message: on to the address of today,
     * for who may open it. To everybody else a number that exists looks like one that does not.
     */
    public function numbered(int $number, string $rest): RedirectResponse
    {
        if (! self::user()) {
            return $this->signInFirst();
        }

        abort_unless(self::isOpen(), 404);
        $company = Partners::find(self::user(), $number) ?? abort(404);

        if (preg_match('~^clearances/(\d+)(/pack)?~', $rest, $file)) {
            return redirect()->route(isset($file[2]) ? 'account.customs-pack' : 'account.clearance', [$company, BrokerDesk::find($company, (int) $file[1]) ?? abort(404)]);
        }

        [$page, $tracking, $receipt] = [...explode('/', $rest), null, null];

        return match (true) {
            $page === 'trucks' && $tracking !== null => redirect()->route($receipt === 'receipt' ? 'account.receipt' : 'account.truck', [$company, $tracking]),
            default => redirect()->route('account.page', [$company, $page]),
        };
    }

    public function signOut(): RedirectResponse
    {
        PhoneLogin::signOut();

        return redirect()->route('account');
    }

    /** Shown in the menu and after a request only when a merchant can really sign in. */
    public static function isOpen(): bool
    {
        return config('sarh.features.client_portal') && (Provider::ready() !== [] || app(PhoneLogin::class)->isOpen());
    }

    /** Who is signed in by phone or with Google; our staff are not. */
    public static function user(): ?User
    {
        $user = auth()->user();

        if (! $user instanceof User || ! $user->isClient()) {
            return null;
        }

        if (PhoneLogin::isOver($user)) {
            PhoneLogin::signOut();

            return null;
        }

        return $user;
    }

    private function signInFirst(): RedirectResponse
    {
        abort_unless(self::isOpen(), 404);

        return redirect()->route('account');
    }

    /** Someone else's company looks like one that does not exist. */
    private function company(string $code, ?OrganizationType $type = null): Organization
    {
        abort_unless(self::isOpen(), 404);
        $company = Partners::byCode(self::user(), $code);

        return $company && ($type === null || $company->type === $type) ? $company : abort(404);
    }

    /** A new merchant has requests before there is an order to look at. */
    private static function firstPage(Organization $company): PartnerPage
    {
        $hasOrders = $company->type !== OrganizationType::Merchant || Order::query()->where('merchant_id', $company->id)->exists();

        return $hasOrders ? PartnerPage::of($company->type)[0] : PartnerPage::Requests;
    }
}
