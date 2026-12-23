<?php

namespace App\Livewire;

use App\Http\Controllers\AccountController;
use App\Merchants\MerchantAccount;
use App\Models\User;
use App\PhoneLogin\PhoneLogin;
use App\Support\Digits;
use App\Support\Phone;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** /account: sign in with the phone a request was sent from, then follow those requests. */
class MerchantRequests extends Component
{
    /** Set by the quote form after a request, so the phone need not be typed again. */
    public const PHONE_KEY = 'account.phone';

    public string $phone = '';

    public string $code = '';

    #[Locked]
    public ?string $sentTo = null;

    public function mount(): void
    {
        $this->phone = (string) session(self::PHONE_KEY, '');
    }

    public function sendCode(PhoneLogin $login): void
    {
        abort_unless(AccountController::isOpen(), 404);
        $this->resetValidation();
        $this->sentTo = $login->request($this->phone, request()->ip());
        $this->code = '';
        $this->dispatch('code-sent');
    }

    public function verify(PhoneLogin $login): void
    {
        abort_unless(AccountController::isOpen() && $this->sentTo !== null, 404);
        $this->resetValidation();
        $login->verify($this->sentTo, (string) preg_replace('/\D+/', '', Digits::latin($this->code)));
        // A full load: the session and its CSRF token are new.
        $this->redirectRoute('account');
    }

    public function changePhone(): void
    {
        $this->reset('sentTo', 'code');
        $this->resetValidation();
    }

    public function signOut(): void
    {
        PhoneLogin::signOut();
        $this->redirectRoute('account');
    }

    public function render(): View
    {
        $user = auth()->user();
        $user = $user instanceof User && $user->isPhoneUser() ? $user : null;
        $company = $user ? MerchantAccount::claim($user) : null;

        return view('livewire.merchant-requests', [
            'user' => $user,
            'company' => $company,
            'requests' => $company ? MerchantAccount::requests($company) : collect(),
            'masked' => $this->sentTo ? Phone::masked($this->sentTo) : null,
        ]);
    }
}
