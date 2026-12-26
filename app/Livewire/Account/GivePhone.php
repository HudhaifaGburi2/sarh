<?php

namespace App\Livewire\Account;

use App\Http\Controllers\AccountController;
use App\Livewire\Account\Concerns\AsksForCode;
use App\Models\User;
use App\PhoneLogin\PhoneLogin;
use App\Sso\KeepPhone;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/** /account/phone: who came with Google tells us their phone. The code comes in only for a number that we know (KeepPhone). */
class GivePhone extends Component
{
    use AsksForCode;

    public function mount(): void
    {
        $this->phone = (string) ($this->user()->given_phone_e164 ?? session(SignIn::PHONE_KEY, ''));
    }

    public function save(KeepPhone $keep, PhoneLogin $login): void
    {
        $this->resetValidation();
        $user = $this->user();

        // They came back to show that the number they gave is theirs.
        if ($user->given_phone_e164 !== null || ! $keep($user, $this->phone)) {
            $this->askForCode($login);

            return;
        }

        $this->redirectRoute('account');
    }

    public function sendCode(PhoneLogin $login): void
    {
        $this->user();
        $this->resetValidation();
        $this->askForCode($login);
    }

    public function verify(PhoneLogin $login, KeepPhone $keep): void
    {
        $given = $this->user();
        $keep->join($given, $this->checkCode($login));
        $this->redirectRoute('account');
    }

    public function render(PhoneLogin $login): View
    {
        return view('livewire.account.give-phone', [...$this->codeForm($login), 'confirming' => $this->user()->given_phone_e164 !== null]);
    }

    private function user(): User
    {
        abort_unless(AccountController::isOpen(), 404);
        $user = AccountController::user();

        return $user && $user->phone_e164 === null ? $user : abort(419);
    }
}
